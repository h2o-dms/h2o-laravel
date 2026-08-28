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

    public function __construct(
        public readonly Dealer $dealer,
        public readonly Lead $lead,
        public readonly ParsedInboundLead $details,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) $this->dealer->name),
            replyTo: [new Address(
                (string) ($this->dealer->reply_to_email ?: $this->dealer->email),
                (string) ($this->dealer->reply_to_name ?: $this->dealer->name),
            )],
            subject: 'New unassigned lead: '.$this->details->displayName(),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.leads.unassigned');
    }
}
