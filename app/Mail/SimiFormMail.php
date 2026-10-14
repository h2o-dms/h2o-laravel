<?php

namespace App\Mail;

use App\Models\Dealer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class SimiFormMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Dealer $dealer,
        public string $mailSubject,
        public string $bodyText,
        public string $pdf,
        public string $filename,
        private ?Address $sender = null,
        private array $uploadedFiles = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->sender ?? app(DealerMailSender::class)->address($this->dealer),
            replyTo: [new Address(
                $this->dealer->reply_to_email ?: $this->dealer->email,
                $this->dealer->reply_to_name ?: $this->dealer->name,
            )],
            subject: $this->mailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.customer-correspondence', text: 'mail.simi-form', with: ['body' => $this->bodyText]);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, $this->filename)
            ->withMime('application/pdf'), ...EmailMessage::attachments($this->uploadedFiles)];
    }
}
