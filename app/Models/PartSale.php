<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use App\Parts\Sales\PartSaleDocumentType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartSale extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'parts_sales';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'document_type' => PartSaleDocumentType::class,
            'gross_total' => 'decimal:2',
            'customer_address_snapshot' => 'array',
            'legacy_header_total' => 'decimal:2',
            'legacy_header_vat' => 'decimal:2',
            'legacy_credited_sale_id' => 'integer',
            'net_total' => 'decimal:2',
            'number' => 'integer',
            'posted_at' => 'datetime',
            'vat_total' => 'decimal:2',
            'xero_tracking' => 'array',
        ];
    }

    public function creditedSale(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_sale_id', 'id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'credited_sale_id', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'customer_id', 'id');
    }

    public function contact(): BelongsTo
    {
        return $this->customer();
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
        return $this->hasMany(PartSaleLine::class, 'part_sale_id', 'id');
    }

    public function partSaleLines(): HasMany
    {
        return $this->lines();
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id', 'id');
    }
}
