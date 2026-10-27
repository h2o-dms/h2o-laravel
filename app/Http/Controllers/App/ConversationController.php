<?php

namespace App\Http\Controllers\App;

use App\Communications\ConversationManager;
use App\Events\ConversationRead;
use App\Http\Controllers\Controller;
use App\Http\Requests\Conversations\StoreConversationRequest;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ConversationController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Conversation::class);
        $user = $request->user();

        return Inertia::render('App/Chat/Index', [
            'conversations' => $this->conversationList($user),
            'users' => User::query()
                ->where('dealer_id', $user->dealer_id)
                ->where('status', 'active')
                ->whereKeyNot($user->getKey())
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(StoreConversationRequest $request, ConversationManager $manager): JsonResponse
    {
        Gate::authorize('create', Conversation::class);
        $conversation = $manager->create(
            $request->user(),
            $request->validated('type'),
            $request->validated('participant_ids'),
            $request->validated('title'),
        );

        return response()->json(['conversation' => $this->conversationData($conversation, $request->user())], 201);
    }

    public function messages(Request $request, int $conversation): JsonResponse
    {
        $model = $this->findConversation($request, $conversation);
        Gate::authorize('view', $model);

        $messages = $model->messages()
            ->with(['author:id,name', 'attachment'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (ConversationMessage $message): array => $this->messageData($message));

        $model->participants()->updateExistingPivot($request->user()->getKey(), ['last_read_at' => now('UTC')]);

        event(new ConversationRead($model, $request->user()->id));

        return response()->json(['messages' => $messages, 'read_receipts' => $model->participants()->pluck('conversation_user.last_read_at', 'users.id')]);
    }

    public function read(Request $request, int $conversation): JsonResponse
    {
        $model = $this->findConversation($request, $conversation);
        Gate::authorize('view', $model);
        $model->participants()->updateExistingPivot($request->user()->getKey(), ['last_read_at' => now('UTC')]);

        event(new ConversationRead($model, $request->user()->id));

        return response()->json(['read_at' => now('UTC')->toIso8601String()]);
    }

    public function leave(Request $request, int $conversation): JsonResponse
    {
        $model = $this->findConversation($request, $conversation);
        Gate::authorize('leave', $model);
        $model->participants()->detach($request->user()->getKey());

        if (! $model->participants()->exists()) {
            $model->update(['status' => 'archived', 'updated_at' => now('UTC')]);
        }

        return response()->json(status: 204);
    }

    /** @return array<int, array<string, mixed>> */
    public function conversationList(User $user): array
    {
        return Conversation::query()
            ->where('dealer_id', $user->dealer_id)
            ->where('status', 'active')
            ->whereHas('participants', fn (Builder $query) => $query->whereKey($user->getKey()))
            ->with(['participants:id,name', 'latestMessage.author:id,name', 'latestMessage.attachment', 'memberships'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Conversation $conversation): array => $this->conversationData($conversation, $user))
            ->all();
    }

    private function conversationData(Conversation $conversation, User $user): array
    {
        $membership = $conversation->memberships->firstWhere('user_id', $user->getKey());
        $unread = $conversation->messages()
            ->where(fn (Builder $query) => $query
                ->whereNull('author_id')
                ->orWhere('author_id', '!=', $user->getKey()))
            ->when($membership?->last_read_at, fn (Builder $query, $readAt) => $query->where('created_at', '>', $readAt))
            ->count();
        $other = $conversation->participants->first(fn (User $participant) => $participant->isNot($user));

        return [
            'id' => $conversation->getKey(),
            'type' => $conversation->type,
            'title' => $conversation->type === 'direct' ? ($other?->name ?: $conversation->title) : $conversation->title,
            'participants' => $conversation->participants->map->only(['id', 'name'])->values(),
            'unread_count' => $unread,
            'updated_at' => $conversation->updated_at?->toIso8601String(),
            'latest_message' => $conversation->latestMessage ? $this->messageData($conversation->latestMessage) : null,
            'can_leave' => $conversation->type === 'group',
            'can_send' => $conversation->type !== 'system',
        ];
    }

    private function messageData(ConversationMessage $message): array
    {
        $attachment = $message->attachment;

        return [
            'id' => $message->getKey(),
            'conversation_id' => $message->conversation_id,
            'author' => ['id' => $message->author_id, 'name' => $message->author?->name ?? 'System'],
            'content' => $message->content,
            'type' => $message->type,
            'created_at' => $message->created_at?->toIso8601String(),
            'attachment' => $attachment ? [
                'id' => $attachment->getKey(),
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'url' => route('app.conversation-attachments.show', $attachment),
            ] : null,
        ];
    }

    private function findConversation(Request $request, int $id): Conversation
    {
        return Conversation::query()
            ->where('dealer_id', $request->user()->dealer_id)
            ->with(['participants:id,name', 'memberships'])
            ->findOrFail($id);
    }
}
