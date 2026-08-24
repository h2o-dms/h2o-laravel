<?php

namespace App\Models;

use App\FinancialDocuments\FinancialDocumentDirection;
use App\FinancialDocuments\FinancialDocumentFamily;
use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialDocument extends LegacyModel
{
    use BelongsToDealer;

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'counterparty_address_snapshot' => 'array',
            'direction' => FinancialDocumentDirection::class,
            'document_date' => 'date',
            'document_type' => FinancialDocumentType::class,
            'family' => FinancialDocumentFamily::class,
            'gross_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'number' => 'integer',
            'posted_at' => 'datetime',
            'vat_total' => 'decimal:2',
        ];
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'counterparty_id', 'id');
    }

    public function creditedDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_document_id', 'id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'credited_document_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FinancialDocumentLine::class, 'financial_document_id', 'id');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id', 'id');
    }

    public function label(): string
    {
        $family = $this->family instanceof FinancialDocumentFamily
            ? $this->family
            : FinancialDocumentFamily::from((string) $this->family);

        return $family->prefix().'-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }
}
