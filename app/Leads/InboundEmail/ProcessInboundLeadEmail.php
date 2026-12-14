<?php

namespace App\Leads\InboundEmail;

use App\Communications\ConversationManager;
use App\Mail\UnassignedInboundLeadMail;
use App\Models\Dealer;
use App\Models\Lead;
use App\Models\LeadEmail;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\UserNotificationPublisher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class ProcessInboundLeadEmail
{
    public function __construct(
        private readonly InboundLeadEmailParser $parser,
        private readonly UserNotificationPublisher $notifications,
        private readonly ConversationManager $conversations,
    ) {}

    public function handle(int $dealerId, InboundEmailMessage $message): bool
    {
        if (($message->receivedAt && $message->receivedAt->lt(now('UTC')->subDays(7)))
            || ! $this->parser->isLeadEnquiry($message)) {
            $this->recordIgnored($dealerId, $message);

            return true;
        }

        $parsed = $this->parser->parse($message);

        $result = DB::transaction(function () use ($dealerId, $message, $parsed): array {
            $email = LeadEmail::query()
                ->where('dealer_id', $dealerId)
                ->where('message_id', $message->messageId)
                ->lockForUpdate()
                ->first();

            if ($email?->status === 'processed' || $email?->status === 'failed') {
                return ['duplicate' => true];
            }

            $email ??= LeadEmail::query()->create([
                'dealer_id' => $dealerId,
                'message_id' => $message->messageId,
                'from_address' => $message->from ?: null,
                'reply_to_address' => $message->replyTo ?: null,
                'subject' => $message->subject ?: null,
                'body' => $message->textBody !== '' ? $message->textBody : $message->htmlBody,
                'provider' => $parsed->source->value,
                'received_at' => $message->receivedAt ?: now('UTC'),
                'status' => 'imported',
                'attempts' => 0,
            ]);
            $email->increment('attempts');

            if (! $parsed->isContactable()) {
                $email->update([
                    'status' => 'failed',
                    'failure_reason' => 'No valid email address or phone number was found.',
                    'processed_at' => now('UTC'),
                ]);

                return ['invalid' => true];
            }

            $lead = $this->findOpenLead($dealerId, $parsed);
            $new = ! $lead;

            if ($lead) {
                $updates = [];
                if (blank($lead->email) && $parsed->email !== '') {
                    $updates['email'] = $parsed->email;
                }
                if (blank($lead->mobile_number) && $parsed->phone !== '') {
                    $updates['mobile_number'] = $parsed->phone;
                }
                if ($updates !== []) {
                    $updates['updated_at'] = now('UTC');
                    $lead->update($updates);
                }
            } else {
                $lead = Lead::query()->create([
                    'dealer_id' => $dealerId,
                    'email' => $parsed->email ?: null,
                    'first_name' => $parsed->firstName,
                    'last_name' => $parsed->lastName ?: null,
                    'phone_number' => null,
                    'mobile_number' => $parsed->phone,
                    'salesperson_id' => null,
                    'status' => 'active',
                    'source' => $parsed->source->value,
                    'address' => [],
                    'custom' => [],
                    'created_date' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            $vehicle = $this->findVehicle($dealerId, $parsed->registration);
            if ($vehicle) {
                $exists = $lead->leadVehicles()
                    ->where('vehicle_id', $vehicle->getKey())
                    ->where('status', 'active')
                    ->exists();

                if (! $exists) {
                    $lead->leadVehicles()->create([
                        'dealer_id' => $dealerId,
                        'vehicle_id' => $vehicle->getKey(),
                        'registration' => $parsed->registration ?: (string) $vehicle->registration,
                        'make' => $parsed->make ?: (string) $vehicle->make_name,
                        'model' => $parsed->model ?: (string) $vehicle->model_name,
                        'trim' => $vehicle->trim ?: null,
                        'saved' => now('UTC'),
                        'custom' => [],
                        'image' => $vehicle->extra?->image,
                        'status' => 'active',
                    ]);
                }
            }

            $assignedUser = null;
            if (blank($lead->salesperson_id) && $vehicle?->salesperson_id) {
                $assignedUser = User::query()
                    ->whereKey($vehicle->salesperson_id)
                    ->where('dealer_id', $dealerId)
                    ->where('status', 'active')
                    ->first();

                if ($assignedUser) {
                    $lead->update(['salesperson_id' => $assignedUser->getKey(), 'updated_at' => now('UTC')]);
                }
            }

            $summary = collect([
                $parsed->displayName() !== 'Unnamed lead' ? $parsed->displayName() : null,
                $parsed->phone ?: null,
                $parsed->email ?: null,
                $parsed->registration ?: null,
            ])->filter()->implode(' - ');

            $lead->notes()->create([
                'dealer_id' => $dealerId,
                'content' => trim(($summary !== '' ? $summary."\n\n" : '').$parsed->message),
                'author_user_id' => null,
                'author_name' => 'System',
                'type' => 'general',
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            $email->update([
                'lead_id' => $lead->getKey(),
                'provider' => $parsed->source->value,
                'status' => 'processed',
                'failure_reason' => null,
                'processed_at' => now('UTC'),
            ]);

            return [
                'duplicate' => false,
                'new' => $new,
                'lead' => $lead,
                'assigned_user' => $assignedUser,
                'email_id' => $email->id,
            ];
        });

        if (($result['duplicate'] ?? false) || ($result['invalid'] ?? false)) {
            return true;
        }

        $lead = $result['lead'];
        $assignedUser = $result['assigned_user'] ?? User::query()->where('dealer_id', $dealerId)
            ->where('status', 'active')->find($lead->salesperson_id);
        $this->alertRecipients($lead, $parsed, $assignedUser, $result['new'], $result['email_id']);

        return true;
    }

    private function recordIgnored(int $dealerId, InboundEmailMessage $message): void
    {
        DB::transaction(function () use ($dealerId, $message): void {
            if (LeadEmail::query()
                ->where('dealer_id', $dealerId)
                ->where('message_id', $message->messageId)
                ->lockForUpdate()
                ->exists()) {
                return;
            }

            LeadEmail::query()->create([
                'dealer_id' => $dealerId,
                'message_id' => $message->messageId,
                'from_address' => $message->from ?: null,
                'reply_to_address' => $message->replyTo ?: null,
                'subject' => $message->subject ?: null,
                'body' => $message->textBody !== '' ? $message->textBody : $message->htmlBody,
                'provider' => $this->parser->sourceFor($message)->value,
                'received_at' => $message->receivedAt ?: now('UTC'),
                'status' => 'ignored',
                'attempts' => 1,
                'failure_reason' => $message->receivedAt && $message->receivedAt->lt(now('UTC')->subDays(7))
                    ? 'Message is older than seven days.'
                    : 'Message subject is not a recognised lead enquiry.',
                'processed_at' => now('UTC'),
            ]);
        });
    }

    private function findOpenLead(int $dealerId, ParsedInboundLead $parsed): ?Lead
    {
        if ($parsed->email !== '') {
            $lead = Lead::query()
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->whereRaw('LOWER(TRIM(email)) = ?', [strtolower($parsed->email)])
                ->latest('id')
                ->first();
            if ($lead) {
                return $lead;
            }
        }

        return $parsed->phone !== ''
            ? Lead::query()
                ->where('dealer_id', $dealerId)
                ->where('status', 'active')
                ->where('mobile_number', $parsed->phone)
                ->latest('id')
                ->first()
            : null;
    }

    private function findVehicle(int $dealerId, string $registration): ?Vehicle
    {
        if ($registration === '') {
            return null;
        }

        return Vehicle::query()
            ->where('dealer_id', $dealerId)
            ->whereRaw("UPPER(REPLACE(REPLACE(registration, ' ', ''), '-', '')) = ?", [$registration])
            ->whereIn('status', ['stock', 'awaiting invoice', 'awaiting approval'])
            ->with('extra')
            ->latest('id')
            ->first();
    }

    private function alertRecipients(Lead $lead, ParsedInboundLead $details, ?User $owner, bool $new, int $emailId): void
    {
        $dealer = Dealer::query()->findOrFail($lead->dealer_id);
        $recipients = $owner ? collect([$owner]) : User::query()
            ->where('dealer_id', $lead->dealer_id)->where('status', 'active')->get()
            ->filter(fn (User $user): bool => in_array($user->accessLevel(), ['sales manager', 'sales executive'], true));
        $heading = match (true) {
            ! $new => 'New enquiry on lead',
            $owner !== null => 'New lead assigned',
            default => 'New unassigned lead',
        };
        $body = match (true) {
            ! $new => 'An existing lead has sent another enquiry.',
            $owner !== null => 'A lead for one of your vehicles was assigned to you.',
            default => 'A new imported lead needs a salesperson.',
        };

        foreach ($recipients as $recipient) {
            $this->alertUser($recipient, $lead, $heading, $body, $new, $emailId);
        }

        $addresses = $recipients->pluck('email')->filter()->unique()->values()->all();
        if ($addresses === [] && filled($dealer->email)) {
            $addresses = [$dealer->email];
        }
        if ($addresses !== []) {
            Mail::to($addresses)->queue(new UnassignedInboundLeadMail($dealer, $lead, $details, $heading, $body));
        }
    }

    private function alertUser(User $user, Lead $lead, string $heading, string $body, bool $new, int $emailId): void
    {
        $link = route('app.leads.show', $lead);
        $this->notifications->publish(
            $user,
            $new ? 'lead.imported' : 'lead.enquiry',
            $heading.': '.trim($lead->first_name.' '.$lead->last_name),
            $body,
            $link,
            ['lead_id' => $lead->getKey()],
            'lead-email:'.$emailId.':'.$user->getKey(),
        );
        $this->conversations->sendSystem($user, $body."\n".$link, 'text');
    }
}
