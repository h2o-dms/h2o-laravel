<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

class Contact extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'contacts';

    public function scopeRecentUse(Builder $query, int $dealerId, string $table, string $foreignKey, string $dateColumn, array $filters = []): Builder
    {
        $history = DB::table($table)->where('dealer_id', $dealerId)->where($filters)->where($foreignKey, '>', 0)
            ->select("{$foreignKey} as recent_contact_id")->selectRaw("MAX({$dateColumn}) as last_used")->groupBy($foreignKey);

        return $query->select('contacts.*')->leftJoinSub($history, 'contact_usage', 'contact_usage.recent_contact_id', '=', 'contacts.id')
            ->orderByDesc('contact_usage.last_used')->orderByDesc('contacts.id');
    }

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'comms' => 'array',
            'created_date' => 'datetime',
            'custom' => 'array',
            'gdpr' => 'array',
            'last_customer_email_at' => 'datetime',
            'last_mailshot_on' => 'date',
        ];
    }

    public function contactDeposits(): HasMany
    {
        return $this->hasMany(ContactDeposit::class, 'contact_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function financialDocuments(): HasMany
    {
        return $this->hasMany(FinancialDocument::class, 'counterparty_id', 'id');
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'contact_id', 'id');
    }

    public function lastSuppliedParts(): HasMany
    {
        return $this->hasMany(Part::class, 'last_supplier_id', 'id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'customer_id', 'id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(Link::class, 'contact_id', 'id');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function overheadTransactions(): HasMany
    {
        return $this->hasMany(OverheadTransaction::class, 'contact_id', 'id');
    }

    public function partPurchases(): HasMany
    {
        return $this->hasMany(PartPurchase::class, 'supplier_id', 'id');
    }

    public function partSales(): HasMany
    {
        return $this->hasMany(PartSale::class, 'customer_id', 'id');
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

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'customer_id', 'id');
    }

    public function suppliedVehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'supplier_id', 'id');
    }

    public function tradeInVehicleExtras(): HasMany
    {
        return $this->hasMany(VehicleExtra::class, 'trade_in_contact_id', 'id');
    }

    public function vehicleSupplierCreditNotes(): HasMany
    {
        return $this->hasMany(VehicleSupplierCreditNote::class, 'supplier_id', 'id');
    }
}
