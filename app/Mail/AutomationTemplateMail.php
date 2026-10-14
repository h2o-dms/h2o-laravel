<?php

namespace App\Mail;

use App\Models\Dealer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class AutomationTemplateMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Dealer $dealer,
        public readonly string $mailSubject,
        public readonly string $mailContent,
        public readonly ?string $replyAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: app(DealerMailSender::class)->address($this->dealer),
            replyTo: $this->replyAddress ? [new Address($this->replyAddress)] : [],
            subject: $this->mailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.automations.template');
    }
}
