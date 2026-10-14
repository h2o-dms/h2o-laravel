<?php

namespace App\Mail;

use App\Models\Reminder;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReminderDueMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reminder $reminder, public User $recipient) {}

    public function envelope(): Envelope
    {
        $dealer = $this->reminder->dealer;

        return new Envelope(
            from: app(DealerMailSender::class)->address($dealer),
            replyTo: [new Address(
                $dealer->reply_to_email ?: $dealer->email,
                $dealer->reply_to_name ?: $dealer->name,
            )],
            subject: 'Reminder due: '.$this->reminder->title,
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.reminders.due');
    }
}
