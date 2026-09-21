<?php

namespace App\Contacts;

use App\Models\Contact;

class ActiveContactEmail
{
    public const MESSAGE = 'An active contact with this email already exists for this dealer.';

    public static function exists(string $email, int $dealerId, ?int $exceptContactId = null): bool
    {
        $email = self::normalize($email);

        if ($email === '') {
            return false;
        }

        return Contact::query()
            ->forDealer($dealerId)
            ->where('status', 'active')
            ->where(function ($query) use ($email): void {
                $query->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                    ->orWhereRaw('LOWER(TRIM(alt_email)) = ?', [$email]);
            })
            ->when($exceptContactId, fn ($query) => $query->whereKeyNot($exceptContactId))
            ->exists();
    }

    public static function normalize(mixed $email): string
    {
        return is_string($email) ? mb_strtolower(trim($email)) : '';
    }
}
