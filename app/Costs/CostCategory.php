<?php

namespace App\Costs;

enum CostCategory: string
{
    case Administration = 'administration';
    case Other = 'other';
    case Overhead = 'overhead';
    case QuoteAddOn = 'quote_add_on';
    case Reconditioning = 'reconditioning';
    case ServiceAftersales = 'service_aftersales';
    case TaxesAndCharges = 'taxes_and_charges';
    case Transactions = 'transactions';
    case Warranty = 'warranty';

    public function label(): string
    {
        return match ($this) {
            self::Administration => 'Administration',
            self::Other => 'Other',
            self::Overhead => 'Overheads',
            self::QuoteAddOn => 'Quote Add-ons',
            self::Reconditioning => 'Reconditioning',
            self::ServiceAftersales => 'Service Aftersales',
            self::TaxesAndCharges => 'Taxes & Charges',
            self::Transactions => 'Transactions',
            self::Warranty => 'Warranty',
        };
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $category): array => [
                'value' => $category->value,
                'label' => $category->label(),
            ],
            self::cases(),
        );
    }
}
