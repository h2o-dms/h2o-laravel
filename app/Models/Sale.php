<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Sale extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'sales';

    protected function casts(): array
    {
        return [
            'cancelled_at' => 'datetime',
            'costs' => 'decimal:2',
            'costs_vat' => 'decimal:2',
            'date' => 'datetime',
            'days' => 'integer',
            'demo' => 'boolean',
            'discount' => 'decimal:2',
            'expected_date' => 'datetime',
            'finance_subsidy' => 'decimal:2',
            'finance_details' => 'array',
            'financial_document_id' => 'integer',
            'gross_net_profit' => 'decimal:2',
            'gross_profit' => 'decimal:2',
            'net_invoice' => 'decimal:2',
            'net_profit' => 'decimal:2',
            'parts' => 'decimal:2',
            'parts_vat' => 'decimal:2',
            'retail_price' => 'decimal:2',
            'vat' => 'decimal:2',
        ];
    }

    public function charges(): HasMany
    {
        return $this->hasMany(SaleCharge::class, 'sale_id', 'id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id', 'id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(VehicleSaleCreditNote::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'customer_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function extra(): HasOne
    {
        return $this->hasOne(SaleExtra::class, 'id', 'id');
    }

    public function financial(): HasOne
    {
        return $this->hasOne(SaleFinancial::class, 'sale_id', 'id');
    }

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class, 'financial_document_id', 'id');
    }

    public function reminders(): MorphMany
    {
        return $this->morphMany(
            Reminder::class,
            'linkedObject',
            'linked_object_type',
            'linked_object_id',
            'id',
        );
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id', 'id');
    }

    public function paymentPartner(): BelongsTo
    {
        return $this->belongsTo(PaymentPartner::class, 'payment_partner_id', 'id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'id');
    }
}
