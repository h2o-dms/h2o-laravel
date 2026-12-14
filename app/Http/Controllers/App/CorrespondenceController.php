<?php

namespace App\Http\Controllers\App;

use App\Contacts\ContactActivity;
use App\Contacts\ContactData;
use App\Documents\CommercialInvoicePdf;
use App\Documents\InvoiceData;
use App\Http\Controllers\Controller;
use App\Mail\CustomerCorrespondenceMail;
use App\Mail\DealerMailSender;
use App\Mail\EmailMessage;
use App\Models\Contact;
use App\Models\Dealer;
use App\Models\EmailTemplate;
use App\Models\Lead;
use App\Models\OutboundEmail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class CorrespondenceController extends Controller
{
    public function show(string $type, int $id, InvoiceData $invoices, DealerMailSender $senders, ContactActivity $activity)
    {
        [$record, $invoice, $name, $email, $canSend] = $this->resolve($type, $id, $invoices);
        $dealer = Dealer::query()->findOrFail($record->dealer_id);
        $sender = $senders->address($dealer, request()->user());
        $tokens = ['[DEALER]' => $dealer->name, '[NAME]' => $name, '[FIRST NAME]' => $record->first_name ?: $name, '[EMAIL]' => $email, '[INVOICE NUMBER]' => $invoice['document'] ?? '', '[DATE]' => now()->format('d/m/Y'), '[REGISTRATION]' => $record->registration ?? '', '[CONTACT NUMBER]' => $dealer->contact_number ?? '', '[USERNAME]' => request()->user()->name];
        $recipients = $record instanceof Contact
            ? $activity->customers($dealer->id)->whereKey($record->id)
            : $activity->emailRecipients($dealer->id, (string) $email);

        return Inertia::render('App/Correspondence/Show', [
            'title' => $invoice['document'] ?? $name, 'action' => route('app.correspondence.send', [$type, $id]),
            'defaults' => ['to' => $email ?: '', 'reply_to' => $dealer->reply_address ?: $dealer->email ?: config('mail.from.address'), 'subject' => $invoice['document'] ?? '', 'content' => '', 'cc' => '', 'request_uuid' => (string) Str::uuid()],
            'can_send' => $canSend, 'attachment_url' => $invoice ? route('app.invoice-pdf.show', [$type, $id]) : null,
            'sender' => ['name' => $sender->name, 'address' => $sender->address],
            'contact_review_required' => $type !== 'user' && $activity->requiringReview($recipients, $dealer->id)->exists(),
            'templates' => EmailTemplate::query()->forDealer($record->dealer_id)->where('channel', 'email')->where('status', 'active')->orderBy('name')->get()->map(fn ($template) => [
                'id' => $template->id, 'name' => $template->name, 'subject' => strtr($template->subject ?: '', $tokens),
                'content' => EmailMessage::html(strtr($template->content ?: '', $tokens)), 'reply_to' => $template->reply_address,
            ]),
            'history' => OutboundEmail::query()->forDealer($record->dealer_id)->where('person_type', $type)->where('person', $id)->orderByDesc('id')->paginate(15)->through(fn ($mail) => [
                'id' => $mail->id, 'to' => $mail->to, 'cc' => is_array($mail->c_c) ? implode(', ', $mail->c_c) : '', 'subject' => $mail->subject,
                'content' => EmailMessage::html($mail->content), 'status' => $mail->status, 'date' => $mail->sent_at?->toIso8601String() ?? $mail->created_at?->toIso8601String(), 'attachment' => $mail->attachment,
                'channel' => $mail->channel ?? 'email', 'sender' => $mail->sender,
                'attachments' => array_column($mail->uploaded_attachments ?? [], 'name'),
            ]),
        ]);
    }

    public function send(Request $request, string $type, int $id, InvoiceData $invoices, CommercialInvoicePdf $pdf, DealerMailSender $senders)
    {
        [$record, $invoice, $name, , $canSend] = $this->resolve($type, $id, $invoices);
        abort_unless($canSend, 403);
        $data = $request->validate([
            'to' => ['required', 'email', 'max:255', 'not_regex:/[\r\n]/'], 'reply_to' => ['required', 'email', 'max:255', 'not_regex:/[\r\n]/'],
            'cc' => ['nullable', 'string', 'max:2550', 'not_regex:/[\r\n]/'], 'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'content' => ['required', 'string', 'max:100000'], 'request_uuid' => ['required', 'uuid'],
            ...EmailMessage::attachmentRules(),
        ]);
        $data['content'] = EmailMessage::content($data['content'], 'content');
        $files = $request->file('attachments', []);
        $cc = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['cc'] ?? '')))));
        validator(['cc' => $cc], ['cc' => ['array', 'max:10'], 'cc.*' => ['email', 'max:255']])->validate();
        $attributes = ['person' => $id, 'person_type' => $type, 'to' => $data['to'], 'to_name' => mb_substr((string) $name, 0, 255), 'reply_to' => $data['reply_to'], 'c_c' => $cc, 'subject' => $data['subject'], 'content' => $data['content'], 'uploaded_attachments' => EmailMessage::attachmentMetadata($files)];
        [$mail, $created] = DB::transaction(function () use ($request, $record, $invoice, $data, $attributes): array {
            Dealer::query()->whereKey($record->dealer_id)->lockForUpdate()->firstOrFail();
            $existing = OutboundEmail::query()->forDealer($record->dealer_id)->where('request_uuid', $data['request_uuid'])->first();
            if ($existing) {
                foreach ($attributes as $key => $value) {
                    $previous = match ($key) {
                        'uploaded_attachments' => $existing->$key ?? [],
                        'content' => EmailMessage::html($existing->$key),
                        default => $existing->$key,
                    };
                    if ($value != $previous) {
                        throw ValidationException::withMessages(['request_uuid' => 'This send request has already been used. Reload before composing a different email.']);
                    }
                }

                return [$existing, false];
            }

            return [OutboundEmail::query()->create([...$attributes, 'dealer_id' => $record->dealer_id, 'request_uuid' => $data['request_uuid'],
                'actor_user_id' => $request->user()->id, 'financial_document_id' => $invoice['document_id'] ?? null, 'status' => 'sending',
                'created_at' => now(), 'send_at' => now(), 'unique' => $data['request_uuid'], 'attachment' => $invoice ? 'invoice.pdf' : null]), true];
        });
        if (! $created) {
            if ($mail->status !== 'sent') {
                throw ValidationException::withMessages(['request_uuid' => 'This request is already in progress or its delivery is unconfirmed. Check the history before sending again.']);
            }

            return back()->with('status', 'Email already sent.');
        }
        try {
            $dealer = Dealer::query()->findOrFail($record->dealer_id);
            Mail::to($data['to'])->cc($cc)->send(new CustomerCorrespondenceMail(
                $senders->address($dealer, $request->user()),
                $data['subject'], $data['content'], $data['reply_to'], $invoice ? $pdf->render([$invoice]) : null, $files,
            ));
            $mail->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (\Throwable $exception) {
            $mail->update(['status' => 'unconfirmed']);
            report($exception);
            throw ValidationException::withMessages(['content' => 'Delivery could not be confirmed. Check the email history and recipient before trying again.']);
        }

        return back()->with('status', 'Email sent and recorded in history.');
    }

    private function resolve(string $type, int $id, InvoiceData $invoices): array
    {
        if (in_array($type, ['contact', 'lead', 'user'], true)) {
            $class = match ($type) {
                'contact' => Contact::class, 'lead' => Lead::class, 'user' => User::class
            };
            $record = $class::query()->forCurrentDealer()->where('status', '!=', 'deleted')->findOrFail($id);
            Gate::authorize('view', $record);
            $name = match ($type) {
                'contact' => ContactData::forIndex($record)['display_name'], 'user' => $record->name, default => trim($record->first_name.' '.$record->last_name)
            };

            return [$record, null, $name, $record->email, Gate::allows('update', $record)];
        }
        $record = $invoices->resolve($type, $id);
        $invoice = $invoices->data($record);

        return [$record, $invoice, $invoice['counterparty'], $invoice['counterparty_email'], request()->user()->hasOperationalPermission(['accounts', 'sales manager', 'sales executive', 'salesperson', 'service advisor', 'service manager', 'parts advisor', 'parts manager'])];
    }
}
