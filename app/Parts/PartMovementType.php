<?php

namespace App\Parts;

enum PartMovementType: string
{
    case CustomerReturn = 'customer_return';
    case JobCardConsumption = 'job_card_consumption';
    case ManualAdjustment = 'manual_adjustment';
    case OpeningBalance = 'opening_balance';
    case RetailSale = 'retail_sale';
    case StocktakeAdjustment = 'stocktake_adjustment';
    case SupplierReceipt = 'supplier_receipt';
    case SupplierReturn = 'supplier_return';

    public function label(): string
    {
        return match ($this) {
            self::CustomerReturn => 'Customer return',
            self::JobCardConsumption => 'Job card consumption',
            self::ManualAdjustment => 'Manual adjustment',
            self::OpeningBalance => 'Opening balance',
            self::RetailSale => 'Retail sale',
            self::StocktakeAdjustment => 'Stocktake adjustment',
            self::SupplierReceipt => 'Supplier receipt',
            self::SupplierReturn => 'Supplier return',
        };
    }
}
