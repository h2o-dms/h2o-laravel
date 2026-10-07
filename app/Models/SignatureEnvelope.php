<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SignatureEnvelope extends Model
{
    protected $guarded = [];

    protected $hidden = ['document_content'];

    protected function casts(): array
    {
        return ['document_content' => 'encrypted', 'sent_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
