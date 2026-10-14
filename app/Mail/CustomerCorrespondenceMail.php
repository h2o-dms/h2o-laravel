<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;

final class CustomerCorrespondenceMail extends Mailable
{
    public function __construct(private Address $sender, private string $mailSubject, private string $body, private string $replyAddress, private ?string $pdfBytes = null, private array $uploadedFiles = []) {}

    public function build(): static
    {
        $this->from($this->sender->address, $this->sender->name)
            ->subject($this->mailSubject)->replyTo($this->replyAddress)
            ->view('mail.customer-correspondence', ['body' => $this->body])
            ->text('mail.customer-correspondence-text', ['body' => $this->body]);
        if ($this->pdfBytes !== null) {
            $this->attachData($this->pdfBytes, 'invoice.pdf', ['mime' => 'application/pdf']);
        }

        return $this;
    }

    public function attachments(): array
    {
        return EmailMessage::attachments($this->uploadedFiles);
    }
}
