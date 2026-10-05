<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Quote extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'quotes';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'apr_id' => 'integer',
            'apr_periods_snapshot' => 'array',
            'converted_id' => 'integer',
            'created_at' => 'datetime',
            'date' => 'datetime',
            'document_date' => 'date',
            'gross_total' => 'decimal:2',
            'lead_address_snapshot' => 'array',
            'net_total' => 'decimal:2',
            'number' => 'integer',
            'printed_at' => 'datetime',
            'sent_at' => 'datetime',
            'trade_in' => 'array',
            'update_date' => 'datetime',
            'updated_at' => 'datetime',
            'vat_total' => 'decimal:2',
            'version' => 'integer',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function apr(): BelongsTo
    {
        return $this->belongsTo(Apr::class, 'apr_id', 'id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id', 'id');
    }

    public function quoteLines(): HasMany
    {
        return $this->hasMany(QuoteLine::class, 'quote_id', 'id')->orderBy('order');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
