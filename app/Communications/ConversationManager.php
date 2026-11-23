<?php

namespace App\Communications;

use App\Events\ConversationMessageSent;
use App\Jobs\SendBrowserPush;
use App\Mail\ConversationMessageMail;
use App\Models\Conversation;
use App\Models\ConversationAttachment;
use App\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ConversationManager
{
    public function create(User $creator, string $type, array $participantIds, ?string $title): Conversation
    {
        $participantIds = collect($participantIds)
            ->push($creator->getKey())
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        return DB::transaction(function () use ($creator, $type, $participantIds, $title): Conversation {
            if ($type === 'direct') {
                $directKey = $participantIds->implode(':');
                $conversation = Conversation::query()->firstOrCreate([
                    'dealer_id' => $creator->dealer_id,
                    'direct_key' => $directKey,
                ], [
                    'title' => $title ?: 'Direct conversation',
                    'type' => 'direct',
                    'created_by_user_id' => $creator->getKey(),
                    'status' => 'active',
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            } else {
                $conversation = Conversation::query()->create([
                    'dealer_id' => $creator->dealer_id,
                    'direct_key' => null,
                    'title' => trim((string) $title),
                    'type' => 'group',
                    'created_by_user_id' => $creator->getKey(),
                    'status' => 'active',
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            $conversation->participants()->syncWithoutDetaching($participantIds->all());

            return $conversation->fresh(['participants']);
        });
    }

    public function send(Conversation $conversation, User $author, ?string $content, ?UploadedFile $file): ConversationMessage
    {
        $message = DB::transaction(function () use ($conversation, $author, $content, $file): ConversationMessage {
            $type = $file
                ? (str_starts_with((string) $file->getMimeType(), 'image/') ? 'image' : 'file')
                : 'text';

            $message = ConversationMessage::query()->create([
                'author_id' => $author->getKey(),
                'conversation_id' => $conversation->getKey(),
                'content' => trim((string) $content),
                'type' => $type,
                'created_at' => now('UTC'),
            ]);

            if ($file) {
                $storageKey = $file->storeAs(
                    'conversations/'.$conversation->dealer_id.'/'.$conversation->getKey(),
                    Str::uuid().'.'.$file->guessExtension(),
                    'local',
                );

                ConversationAttachment::query()->create([
                    'dealer_id' => $conversation->dealer_id,
                    'message_id' => $message->getKey(),
                    'disk' => 'local',
                    'storage_key' => $storageKey,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ]);
            }

            $conversation->participants()->updateExistingPivot($author->getKey(), ['last_read_at' => now('UTC')]);
            $conversation->forceFill(['updated_at' => now('UTC')])->save();

            return $message->fresh(['author', 'attachment', 'conversation.participants']);
        });

        event(new ConversationMessageSent($message));
        foreach ($message->conversation->participants as $participant) {
            if (! $participant->is($author) && (int) $participant->dealer_id === (int) $conversation->dealer_id) {
                SendBrowserPush::notify($participant, 'chat', 'New chat message', '/app/chat?conversation='.$conversation->getKey());
            }
        }

        $this->queueMessageEmails($message);

        return $message;
    }

    public function sendSystem(User $recipient, string $content, string $type = 'tag'): ConversationMessage
    {
        $message = DB::transaction(function () use ($content, $recipient, $type): ConversationMessage {
            $conversation = Conversation::query()->firstOrCreate([
                'dealer_id' => $recipient->dealer_id,
                'direct_key' => 'system:'.$recipient->getKey(),
            ], [
                'title' => 'System',
                'type' => 'system',
                'created_by_user_id' => null,
                'status' => 'active',
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            $conversation->participants()->syncWithoutDetaching([$recipient->getKey()]);

            $message = ConversationMessage::query()->create([
                'author_id' => null,
                'conversation_id' => $conversation->getKey(),
                'content' => trim($content),
                'type' => $type,
                'created_at' => now('UTC'),
            ]);

            $conversation->forceFill(['updated_at' => now('UTC')])->save();

            return $message->fresh(['author', 'attachment', 'conversation.participants']);
        });

        event(new ConversationMessageSent($message));

        return $message;
    }

    public function deleteAttachment(ConversationAttachment $attachment): void
    {
        Storage::disk($attachment->disk)->delete($attachment->storage_key);
    }

    private function queueMessageEmails(ConversationMessage $message): void
    {
        if (! $message->author_id || $message->type === 'tag') {
            return;
        }

        foreach ($message->conversation->participants as $participant) {
            if ($participant->is($message->author)
                || ! $participant->chat_email_notifications
                || blank($participant->email)) {
                continue;
            }

            $lastReadAt = $participant->pivot?->last_read_at;
            if ($lastReadAt && $lastReadAt->greaterThan(now('UTC')->subMinutes(3))) {
                continue;
            }

            Mail::to($participant->email)->queue((new ConversationMessageMail($message, $participant))->delay(now('UTC')->addMinutes(3)));
        }
    }
}
