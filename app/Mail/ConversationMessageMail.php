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

    public function send($mailer)
    {
        if (! $this->shouldSend()) {
            return;
        }

        return parent::send($mailer);
    }

    public function shouldSend(): bool
    {
        $message = ConversationMessage::query()->find($this->message->id);
        $recipient = $message?->conversation?->participants()->where('users.id', $this->recipient->id)->first();

        return $message && $recipient && $recipient->canAccessApp() && $recipient->chat_email_notifications
            && (int) $recipient->dealer_id === (int) $message->conversation->dealer_id
            && (! $recipient->pivot->last_read_at || $recipient->pivot->last_read_at->lt($message->created_at))
            && ! $message->conversation->messages()->where('id', '>', $message->id)->exists();
    }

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
