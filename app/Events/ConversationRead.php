<?php

namespace App\Events;

use App\Models\Conversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

final class ConversationRead implements ShouldBroadcastNow
{
    public function __construct(public Conversation $conversation, public int $userId) {}

    public function broadcastOn(): array
    {
        return $this->conversation->participants->map(fn ($user) => new PrivateChannel('user.'.$user->id))->all();
    }

    public function broadcastAs(): string
    {
        return 'conversation.read';
    }

    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversation->id, 'user_id' => $this->userId,
            'read_at' => $this->conversation->participants()->where('users.id', $this->userId)->first()?->pivot->last_read_at?->toIso8601String()];
    }
}
