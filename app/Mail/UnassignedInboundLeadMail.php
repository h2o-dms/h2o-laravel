<?php

namespace App\Mail;

use App\Leads\InboundEmail\ParsedInboundLead;
use App\Models\Dealer;
use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UnassignedInboundLeadMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $heading = 'New unassigned lead';

    public string $messageBody = 'A new imported lead needs a salesperson.';

    public function __construct(
        public readonly Dealer $dealer,
        public readonly Lead $lead,
        public readonly ParsedInboundLead $details,
        ?string $heading = null,
        ?string $messageBody = null,
    ) {
        $this->heading = $heading ?? $this->heading;
        $this->messageBody = $messageBody ?? $this->messageBody;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: app(DealerMailSender::class)->address($this->dealer),
            replyTo: [new Address(
                (string) ($this->dealer->reply_to_email ?: $this->dealer->email),
                (string) ($this->dealer->reply_to_name ?: $this->dealer->name),
            )],
            subject: $this->heading.': '.$this->details->displayName(),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.leads.unassigned');
    }
}
