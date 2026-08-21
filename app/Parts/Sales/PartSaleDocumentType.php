<?php

namespace App\Parts\Sales;

enum PartSaleDocumentType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
    case Quote = 'quote';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Parts invoice',
            self::CreditNote => 'Customer credit note',
            self::Quote => 'Parts quote',
        };
    }

    public function documentPrefix(): string
    {
        return match ($this) {
            self::Invoice => 'INV',
            self::CreditNote => 'CN',
            self::Quote => 'QUO',
        };
    }

    public function sequenceFamily(): string
    {
        return match ($this) {
            self::Invoice => 'invoice',
            self::CreditNote => 'credit_note',
            self::Quote => 'quote',
        };
    }
}
