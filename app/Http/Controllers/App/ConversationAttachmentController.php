<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ConversationAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ConversationAttachmentController extends Controller
{
    public function show(Request $request, int $attachment): BinaryFileResponse
    {
        $model = ConversationAttachment::query()
            ->where('dealer_id', $request->user()->dealer_id)
            ->with('message.conversation.participants')
            ->findOrFail($attachment);
        Gate::authorize('view', $model->message->conversation);

        abort_unless(Storage::disk($model->disk)->exists($model->storage_key), 404);

        $headers = ['Content-Type' => $model->mime_type ?: 'application/octet-stream'];
        if (! str_starts_with((string) $model->mime_type, 'image/')) {
            $headers['Content-Disposition'] = 'attachment; filename="'.addslashes($model->original_name).'"';
        }

        return response()->file(Storage::disk($model->disk)->path($model->storage_key), $headers);
    }
}
