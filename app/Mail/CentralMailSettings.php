<?php

namespace App\Mail;

use App\Models\MailSetting;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

final class CentralMailSettings
{
    public function current(): ?MailSetting
    {
        if (! Schema::hasTable('mail_settings')) {
            return null;
        }

        return MailSetting::query()->first();
    }

    public function apply(): void
    {
        $settings = $this->current();

        if (! $settings?->enabled) {
            return;
        }

        Config::set('mail.default', $settings->mailer);
        Config::set('mail.mailers.smtp', [
            ...config('mail.mailers.smtp', []),
            'transport' => 'smtp',
            'scheme' => $settings->scheme,
            'host' => $settings->host,
            'port' => $settings->port,
            'username' => $settings->username,
            'password' => $settings->password,
        ]);
        Config::set('mail.from.address', $settings->from_address);
        Config::set('mail.from.name', $settings->from_name);
    }
}
