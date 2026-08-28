<?php

namespace App\Events;

use App\Models\ConversationMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ConversationMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public ConversationMessage $message) {}

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('conversation.'.$this->message->conversation_id)];

        foreach ($this->message->conversation->participants as $participant) {
            $channels[] = new PrivateChannel('user.'.$participant->getKey());
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'conversation.message';
    }

    public function broadcastWith(): array
    {
        $attachment = $this->message->attachment;

        return ['message' => [
            'id' => $this->message->getKey(),
            'conversation_id' => $this->message->conversation_id,
            'author' => [
                'id' => $this->message->author_id,
                'name' => $this->message->author?->name ?? 'System',
            ],
            'content' => $this->message->content,
            'type' => $this->message->type,
            'created_at' => $this->message->created_at?->toIso8601String(),
            'attachment' => $attachment ? [
                'id' => $attachment->getKey(),
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'url' => route('app.conversation-attachments.show', $attachment),
            ] : null,
        ]];
    }
}
