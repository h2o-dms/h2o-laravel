<?php

namespace App\FinancialDocuments;

enum FinancialDocumentFamily: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
    case Quote = 'quote';
    case SupplierInvoice = 'supplier_invoice';
    case SupplierCreditNote = 'supplier_credit_note';

    public function prefix(): string
    {
        return match ($this) {
            self::Invoice => 'INV',
            self::CreditNote => 'CN',
            self::Quote => 'Q',
            self::SupplierInvoice => 'BILL',
            self::SupplierCreditNote => 'SCN',
        };
    }
}
