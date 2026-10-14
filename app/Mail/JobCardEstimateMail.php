<?php

namespace App\Mail;

use App\Models\JobCard;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class JobCardEstimateMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobCard $jobCard,
        public string $mailSubject,
        public ?string $introMessage,
        private ?Address $sender = null,
        private array $uploadedFiles = [],
    ) {}

    public function envelope(): Envelope
    {
        $dealer = $this->jobCard->dealer;
        $replyToEmail = $dealer->reply_to_email ?: $dealer->email;

        return new Envelope(
            from: $this->sender ?? app(DealerMailSender::class)->address($dealer),
            replyTo: $replyToEmail ? [new Address(
                $replyToEmail,
                $dealer->reply_to_name ?: $dealer->name,
            )] : [],
            subject: $this->mailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.job-cards.estimate', text: 'mail.job-cards.estimate-text');
    }

    public function attachments(): array
    {
        return EmailMessage::attachments($this->uploadedFiles);
    }
}
