<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleFinancial extends Model
{
    protected $guarded = [];

    protected $primaryKey = 'sale_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected function casts(): array
    {
        $decimalColumns = [
            'vehicle_retail_gross',
            'sale_charges_net',
            'sale_charges_vat',
            'sale_charges_gross',
            'invoice_net',
            'invoice_vat',
            'invoice_gross',
            'purchase_net',
            'purchase_vat',
            'purchase_gross',
            'taxes_and_charges_net',
            'taxes_and_charges_vat',
            'taxes_and_charges_gross',
            'warranty_cost_net',
            'warranty_cost_vat',
            'warranty_cost_gross',
            'administration_cost_net',
            'administration_cost_vat',
            'administration_cost_gross',
            'reconditioning_cost_net',
            'reconditioning_cost_vat',
            'reconditioning_cost_gross',
            'aftersales_cost_net',
            'aftersales_cost_vat',
            'aftersales_cost_gross',
            'parts_cost_net',
            'parts_cost_vat',
            'parts_cost_gross',
            'other_cost_net',
            'other_cost_vat',
            'other_cost_gross',
            'total_cost_net',
            'total_cost_vat',
            'total_cost_gross',
            'taxable_vehicle_gross',
            'taxable_margin',
            'vehicle_output_vat',
            'margin_vat',
            'accounting_gross_profit',
            'accounting_net_profit',
            'actual_net_profit',
            'finance_subsidy',
            'profit_including_finance_subsidy',
            'sale_vat_rate',
            'margin_vat_rate',
        ];

        return [
            ...array_fill_keys($decimalColumns, 'decimal:2'),
            'calculated_at' => 'datetime',
            'invoice_locked_at' => 'datetime',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }
}
