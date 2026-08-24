<?php

namespace App\Models;

use App\FinancialDocuments\FinancialDocumentType;
use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OverheadTransaction extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'overheads_transactions';

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'contact_address_snapshot' => 'array',
            'date' => 'date',
            'document_type' => FinancialDocumentType::class,
            'gross_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'number' => 'integer',
            'posted_at' => 'datetime',
            'update_date' => 'datetime',
            'vat_total' => 'decimal:2',
            'xero_tracking' => 'array',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id', 'id');
    }

    public function creditedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_transaction_id', 'id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'credited_transaction_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function financialDocument(): BelongsTo
    {
        return $this->belongsTo(FinancialDocument::class, 'financial_document_id', 'id');
    }

    public function overheadTransactionDocuments(): HasMany
    {
        return $this->hasMany(OverheadTransactionDocument::class, 'transaction_id', 'id');
    }

    public function overheadTransactionLines(): HasMany
    {
        return $this->hasMany(OverheadTransactionLine::class, 'transaction_id', 'id');
    }

    public function lines(): HasMany
    {
        return $this->overheadTransactionLines();
    }

    public function documents(): HasMany
    {
        return $this->overheadTransactionDocuments();
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id', 'id');
    }
}
