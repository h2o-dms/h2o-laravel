<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends LegacyModel
{
    protected $table = 'conversations';

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ConversationUser::class, 'conversation_id', 'id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class, 'conversation_id', 'id');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'conversation_user',
            'conversation_id',
            'user_id',
        )
            ->using(ConversationUser::class)
            ->withPivot('last_read_at');
    }
}
