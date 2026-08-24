<?php

namespace App\FinancialDocuments;

enum FinancialDocumentType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
    case Quote = 'quote';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Invoice',
            self::CreditNote => 'Credit note',
            self::Quote => 'Quote',
        };
    }
}
