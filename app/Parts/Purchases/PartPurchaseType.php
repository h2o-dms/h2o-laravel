<?php

namespace App\Parts\Purchases;

enum PartPurchaseType: string
{
    case CreditNote = 'credit_note';
    case Invoice = 'invoice';

    public function label(): string
    {
        return match ($this) {
            self::CreditNote => 'Supplier credit note',
            self::Invoice => 'Purchase invoice',
        };
    }
}
