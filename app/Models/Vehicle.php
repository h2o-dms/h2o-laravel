<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use App\Vehicles\VehicleStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Vehicle extends LegacyModel
{
    use BelongsToDealer;

    protected $table = 'vehicles';

    protected function casts(): array
    {
        return [
            'archive' => 'boolean',
            'created_date' => 'datetime',
            'date_bought' => 'datetime',
            'purchase_price' => 'decimal:2',
            'sticker_price' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'total_cost_inc_vat' => 'decimal:2',
            'vat' => 'decimal:2',
        ];
    }

    public function isCurrentStock(): bool
    {
        return ! $this->archive && in_array($this->status, VehicleStatus::activeValues(), true);
    }

    public function appliedCosts(): HasMany
    {
        return $this->hasMany(AppliedCost::class, 'vehicle_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function currentSale(): HasOne
    {
        return $this->hasOne(Sale::class, 'vehicle_id', 'id')->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->whereNotIn('status', ['cancelled', 'deleted', 'credited']),
        );
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function extra(): HasOne
    {
        return $this->hasOne(VehicleExtra::class, 'id', 'id');
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'vehicle_id', 'id');
    }

    public function leadVehicles(): HasMany
    {
        return $this->hasMany(LeadVehicle::class, 'vehicle_id', 'id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(Link::class, 'vehicle_id', 'id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_id', 'id');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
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
        return $this->hasMany(Sale::class, 'vehicle_id', 'id');
    }

    public function supplierCreditNote(): HasOne
    {
        return $this->hasOne(VehicleSupplierCreditNote::class);
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id', 'id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'supplier_id', 'id');
    }

    public function tradeInSalesExtras(): HasMany
    {
        return $this->hasMany(SaleExtra::class, 'trade_vehicle_id', 'id');
    }

    public function vatType(): BelongsTo
    {
        return $this->belongsTo(VatType::class, 'vat_type_id', 'id');
    }

    public function vehicleDocuments(): HasMany
    {
        return $this->hasMany(VehicleDocument::class, 'vehicle_id', 'id');
    }

    public function vehicleLogs(): HasMany
    {
        return $this->hasMany(VehicleLog::class, 'vehicle_id', 'id');
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'type_id', 'id');
    }

    public function isNewVehicle(): bool
    {
        $types = collect([$this->type, $this->vehicleType?->type])
            ->map(fn (mixed $type): string => strtolower(trim((string) $type)));

        return $types->contains(fn (string $type): bool => in_array($type, ['new', 'new vehicle'], true));
    }
}
