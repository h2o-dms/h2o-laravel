<?php

namespace App\FinancialDocuments;

enum FinancialDocumentDirection: string
{
    case Receivable = 'receivable';
    case Payable = 'payable';

    public function label(): string
    {
        return $this === self::Receivable ? 'Sales' : 'Purchases';
    }
}
