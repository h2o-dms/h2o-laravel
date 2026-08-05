<?php

namespace App\Leads;

use App\Models\User;
use Illuminate\Support\Collection;

class SalespersonOptions
{
    /** @return Collection<int, array{id:int, name:string}> */
    public function forDealer(int $dealerId): Collection
    {
        return User::query()
            ->where('dealer_id', $dealerId)
            ->where('status', 'active')
            ->whereIn('type', ['sales executive', 'sales manager'])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
            ]);
    }
}
