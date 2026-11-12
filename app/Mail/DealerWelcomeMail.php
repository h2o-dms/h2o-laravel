<?php

namespace App\Mail;

use App\Models\MailSetting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

final class DealerWelcomeMail extends Mailable
{
    private readonly array $template;

    public function __construct(
        private readonly string $dealerName,
        private readonly string $administratorName,
        private readonly string $loginEmail,
        #[\SensitiveParameter] private readonly string $temporaryPassword,
    ) {
        $this->template = self::template(app(CentralMailSettings::class)->current());
    }

    public static function template(?MailSetting $settings): array
    {
        return $settings?->dealer_welcome_template ?? [
            'subject' => 'Your H2O dealer account is ready',
            'body' => '<h1>Welcome to H2O</h1><p>Hi [ADMIN NAME],</p><p>Your administrator account for <strong>[DEALER]</strong> has been created.</p>',
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: Str::squish(strtr($this->template['subject'], $this->tokens())));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.dealers.welcome', text: 'mail.dealers.welcome-text', with: [
            'welcomeMessage' => strtr(EmailMessage::html($this->template['body']), array_map(e(...), $this->tokens())),
            'loginEmail' => $this->loginEmail,
            'temporaryPassword' => $this->temporaryPassword,
            'loginUrl' => rtrim(config('app.url'), '/').route('login', absolute: false),
        ]);
    }

    private function tokens(): array
    {
        return ['[ADMIN NAME]' => $this->administratorName, '[DEALER]' => $this->dealerName];
    }
}
