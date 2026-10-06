<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class CustomerCorrespondenceMail extends Mailable
{
    public function __construct(private string $mailSubject, private string $body, private string $replyAddress, private ?string $pdfBytes = null) {}

    public function build(): static
    {
        $this->subject($this->mailSubject)->replyTo($this->replyAddress)->text('mail.customer-correspondence', ['body' => $this->body]);
        if ($this->pdfBytes !== null) {
            $this->attachData($this->pdfBytes, 'invoice.pdf', ['mime' => 'application/pdf']);
        }

        return $this;
    }
}
