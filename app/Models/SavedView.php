<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavedView extends Model
{
    protected $table = 'views';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'columns' => 'array',
            'created_at' => 'datetime',
            'is_default' => 'boolean',
            'is_system' => 'boolean',
            'legacy_fields' => 'array',
            'legacy_share' => 'array',
            'updated_at' => 'datetime',
        ];
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query
            ->where('dealer_id', $user->dealer_id)
            ->where('status', 'active')
            ->where(function (Builder $query) use ($user): void {
                $query
                    ->where('is_system', true)
                    ->orWhere('visibility', 'dealer')
                    ->orWhere('owner_id', $user->getKey())
                    ->orWhere(function (Builder $query) use ($user): void {
                        $query
                            ->where('visibility', 'selected')
                            ->whereHas('sharedUsers', fn (Builder $query) => $query->whereKey($user->getKey()));
                    });
            });
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id', 'id');
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(UserViewPreference::class, 'view_id', 'id');
    }

    public function sharedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'view_user', 'view_id', 'user_id');
    }
}
