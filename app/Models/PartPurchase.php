<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use App\Parts\Purchases\PartPurchaseType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartPurchase extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'parts_purchases';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'document_date' => 'datetime',
            'gross_total' => 'decimal:2',
            'legacy_net_total' => 'decimal:2',
            'legacy_updated_at' => 'datetime',
            'legacy_vat_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'number' => 'integer',
            'posted_at' => 'datetime',
            'supplier_address_snapshot' => 'array',
            'type' => PartPurchaseType::class,
            'vat_total' => 'decimal:2',
            'xero_tracking' => 'array',
        ];
    }

    public function creditedPurchase(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_purchase_id', 'id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'credited_purchase_id', 'id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'supplier_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class, 'financial_document_id', 'id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PartPurchaseLine::class, 'purchase_id', 'id');
    }

    public function partPurchaseLines(): HasMany
    {
        return $this->lines();
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id', 'id');
    }
}
