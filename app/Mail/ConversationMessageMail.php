<?php

namespace App\Mail;

use App\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class ConversationMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ConversationMessage $message, public User $recipient) {}

    public function envelope(): Envelope
    {
        $dealer = $this->message->conversation->dealer;
        $replyToEmail = $dealer->reply_to_email ?: $dealer->email;

        return new Envelope(
            from: app(DealerMailSender::class)->address($dealer),
            replyTo: $replyToEmail ? [new Address(
                $replyToEmail,
                $dealer->reply_to_name ?: $dealer->name,
            )] : [],
            subject: 'New message from '.($this->message->author?->name ?: 'H2O'),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.chat.message');
    }
}
