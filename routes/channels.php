<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('user.{id}', function (User $user, int $id): bool {
    return $user->canAccessApp() && (int) $user->getKey() === $id;
});

Broadcast::channel('conversation.{conversation}', function (User $user, int $conversation): bool {
    return Conversation::query()
        ->whereKey($conversation)
        ->where('dealer_id', $user->dealer_id)
        ->where('status', 'active')
        ->whereHas('participants', fn ($query) => $query->whereKey($user->getKey()))
        ->exists();
});
