<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vehicle extends LegacyModel
{
    protected $table = 'vehicles';

    public function appliedCosts(): HasMany
    {
        return $this->hasMany(AppliedCost::class, 'vehicle_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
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

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'vehicle_id', 'id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'vehicle_id', 'id');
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
}
