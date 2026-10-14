<?php

namespace App\Mail;

use App\Models\Dealer;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;

final class DealerMailSender
{
    public const MODES = ['dealer', 'user', 'user_dealer'];

    public function mode(Dealer $dealer): string
    {
        return in_array($dealer->email_sender_mode, self::MODES, true)
            ? $dealer->email_sender_mode
            : 'dealer';
    }

    public function address(Dealer $dealer, ?User $sender = null): Address
    {
        $dealerName = $this->cleanName($dealer->name)
            ?: $this->cleanName(config('mail.from.name'))
            ?: 'H2O';
        $userName = $sender && (int) $sender->dealer_id === (int) $dealer->id
            ? $this->cleanName($sender->name)
            : '';
        $name = $userName === '' ? $dealerName : match ($this->mode($dealer)) {
            'user' => $userName,
            'user_dealer' => $userName.' — '.$dealerName,
            default => $dealerName,
        };

        return new Address((string) config('mail.from.address'), $name);
    }

    private function cleanName(?string $name): string
    {
        return trim(preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $name ?? '') ?? '');
    }
}
