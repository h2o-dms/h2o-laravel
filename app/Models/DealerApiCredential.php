<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class DealerApiCredential extends Model
{
    public const SCOPES = ['vehicles', 'contacts', 'customers', 'suppliers', 'vat', 'stocklists', 'models'];

    protected $guarded = [];

    protected $hidden = ['token_hash', 'lovable_token_hash'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'allowed_ips' => 'array', 'scopes' => 'array'];
    }
}
