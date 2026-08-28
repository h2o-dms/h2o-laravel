<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessApp();
    }

    public function create(User $user): bool
    {
        return $user->canAccessApp();
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $user->canAccessApp()
            && (int) $user->dealer_id === (int) $conversation->dealer_id
            && $conversation->status === 'active'
            && $conversation->participants()->whereKey($user->getKey())->exists();
    }

    public function sendMessage(User $user, Conversation $conversation): bool
    {
        return $conversation->type !== 'system' && $this->view($user, $conversation);
    }

    public function leave(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation) && $conversation->type === 'group';
    }
}
