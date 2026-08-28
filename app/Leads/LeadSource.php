<?php

namespace App\Leads;

enum LeadSource: string
{
    case Website = 'website';
    case WalkIn = 'walk-in';
    case Phone = 'phone';
    case Email = 'email';
    case Referral = 'referral';
    case DoneDeal = 'donedeal';
    case Carzone = 'carzone';
    case HappyDealer = 'happydealer';

    public function label(): string
    {
        return match ($this) {
            self::Website => 'Website',
            self::WalkIn => 'Walk-in',
            self::Phone => 'Phone',
            self::Email => 'Email',
            self::Referral => 'Referral',
            self::DoneDeal => 'DoneDeal',
            self::Carzone => 'Carzone',
            self::HappyDealer => 'HappyDealer',
        };
    }

    /** @return array<int, array{value:string, label:string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $source): array => ['value' => $source->value, 'label' => $source->label()],
            self::cases(),
        );
    }
}
