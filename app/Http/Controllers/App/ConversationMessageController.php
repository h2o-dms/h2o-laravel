<?php

namespace App\Http\Controllers\App;

use App\Communications\ConversationManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Conversations\StoreConversationMessageRequest;
use App\Models\Conversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class ConversationMessageController extends Controller
{
    public function store(
        StoreConversationMessageRequest $request,
        int $conversation,
        ConversationManager $manager,
    ): JsonResponse {
        $model = Conversation::query()
            ->where('dealer_id', $request->user()->dealer_id)
            ->with('participants')
            ->findOrFail($conversation);
        Gate::authorize('sendMessage', $model);

        $message = $manager->send(
            $model,
            $request->user(),
            $request->validated('content'),
            $request->file('file'),
        );

        return response()->json(['message_id' => $message->getKey()], 201);
    }
}
