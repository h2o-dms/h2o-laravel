<?php

namespace App\Contacts;

use App\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class ContactActivity
{
    public function customers(int $dealerId): Builder
    {
        return Contact::query()->forDealer($dealerId)
            ->where('contacts.status', 'active')->whereIn('contacts.type', ['customer', 'both']);
    }

    public function requiringReview(Builder $contacts, int $dealerId): Builder
    {
        $day = CarbonImmutable::today(config('h2o.display_timezone'))->subMonthsNoOverflow(3);
        $cutoff = $day->utc();
        $leads = DB::table('leads')->where('leads.dealer_id', $dealerId)->where('leads.status', '!=', 'deleted')
            ->where(function (Query $query) use ($cutoff): void {
                $query->where('leads.created_date', '>', $cutoff)
                    ->orWhereExists(DB::table('lead_emails')->selectRaw('1')->whereColumn('lead_emails.lead_id', 'leads.id')
                        ->whereColumn('lead_emails.dealer_id', 'leads.dealer_id')->where('lead_emails.status', 'processed')
                        ->where('lead_emails.received_at', '>', $cutoff));
            });
        $ids = $this->recentContactIds($dealerId, $cutoff, clone $leads);
        $emails = $this->recentAddresses($dealerId, $cutoff, $leads);

        return $contacts->select('contacts.*')
            ->leftJoinSub($ids, 'recent_contact', 'recent_contact.contact_id', '=', 'contacts.id')
            ->leftJoinSub($emails, 'recent_primary', 'recent_primary.address', '=', DB::raw('LOWER(TRIM(contacts.email))'))
            ->leftJoinSub($emails, 'recent_alternate', 'recent_alternate.address', '=', DB::raw('LOWER(TRIM(contacts.alt_email))'))
            ->whereNull('recent_contact.contact_id')->whereNull('recent_primary.address')->whereNull('recent_alternate.address')
            ->where(function (Builder $query) use ($cutoff): void {
                $query->whereNull('contacts.created_date')->orWhere('contacts.created_date', '<=', $cutoff);
            })->where(function (Builder $query) use ($day): void {
                $query->whereNull('contacts.last_mailshot_on')->orWhere('contacts.last_mailshot_on', '<=', $day->toDateString());
            })->where(function (Builder $query) use ($cutoff): void {
                $query->whereNull('contacts.last_customer_email_at')->orWhere('contacts.last_customer_email_at', '<=', $cutoff);
            });
    }

    public function emailRecipients(int $dealerId, string $email): Builder
    {
        $email = ActiveContactEmail::normalize($email);
        $customers = $this->customers($dealerId);

        if ($email === '') {
            return $customers->whereRaw('1 = 0');
        }

        return $customers->where(function (Builder $query) use ($email): void {
            $query->whereRaw('LOWER(TRIM(contacts.email)) = ?', [$email])
                ->orWhereRaw('LOWER(TRIM(contacts.alt_email)) = ?', [$email]);
        });
    }

    public function recordEmail(int $dealerId, string $email): void
    {
        $sentAt = now('UTC');
        $this->emailRecipients($dealerId, $email)
            ->where(fn (Builder $query) => $query->whereNull('last_customer_email_at')->orWhere('last_customer_email_at', '<', $sentAt))
            ->update(['last_customer_email_at' => $sentAt]);
    }

    private function recentContactIds(int $dealerId, CarbonImmutable $cutoff, Query $leads): Query
    {
        $jobs = DB::table('job_cards')->where('job_cards.dealer_id', $dealerId)->where('job_cards.contact_id', '>', 0)
            ->whereNotIn('job_cards.status', ['deleted', 'cancelled', 'canceled'])->select('job_cards.contact_id');
        $bookings = (clone $jobs)->join('schedules', function (JoinClause $join): void {
            $join->on('schedules.job_id', 'job_cards.id')->on('schedules.dealer_id', 'job_cards.dealer_id');
        });
        $automationEmails = (clone $bookings)->join('automation_scheduled_actions as actions', function (JoinClause $join): void {
            $join->on('actions.subject_id', 'schedules.id')->on('actions.dealer_id', 'schedules.dealer_id');
        })->where('actions.subject_type', 'schedule')->where('actions.action', 'send_email')
            ->where('actions.status', 'sent')->where('actions.executed_at', '>', $cutoff);

        return $leads->where('leads.customer_id', '>', 0)->select('leads.customer_id as contact_id')
            ->union($jobs->where('job_cards.created_date', '>', $cutoff))
            ->union($bookings->whereNotIn('schedules.status', ['deleted', 'cancelled', 'canceled'])->where('schedules.created_date', '>', $cutoff))
            ->union($automationEmails);
    }

    private function recentAddresses(int $dealerId, CarbonImmutable $cutoff, Query $leads): Query
    {
        $emails = DB::table('emails')->where('emails.dealer_id', $dealerId)->where('emails.status', 'sent')
            ->where(fn (Query $query) => $query->whereNull('emails.person_type')->orWhere('emails.person_type', '!=', 'user'))
            ->where(function (Query $query) use ($cutoff): void {
                $query->where('emails.sent_at', '>', $cutoff)
                    ->orWhere(fn (Query $legacy) => $legacy->whereNull('emails.sent_at')->where('emails.send_at', '>', $cutoff));
            })->whereRaw("TRIM(emails.`to`) <> ''")->selectRaw('LOWER(TRIM(emails.`to`)) as address');
        $unlinkedLeads = $leads->where(fn (Query $query) => $query->whereNull('leads.customer_id')->orWhere('leads.customer_id', 0))
            ->whereRaw("TRIM(leads.email) <> ''")->selectRaw('LOWER(TRIM(leads.email))');
        $estimates = DB::table('job_card_activities')->where('dealer_id', $dealerId)
            ->where('action', 'estimate_emailed')->where('created_at', '>', $cutoff)
            ->where('changes->[0]->field', 'Recipient');
        $recipient = $estimates->getGrammar()->wrap('changes->[0]->after');
        $estimates->whereRaw("TRIM({$recipient}) <> ''")->selectRaw("LOWER(TRIM({$recipient}))");

        return $emails->union($unlinkedLeads)->union($estimates);
    }
}
