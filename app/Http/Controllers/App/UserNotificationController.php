<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->userNotifications()->latest()->limit(30)->get();

        return response()->json([
            'unread_count' => $request->user()->userNotifications()->whereNull('read_at')->count(),
            'notifications' => $notifications,
        ]);
    }

    public function read(Request $request, int $notification): JsonResponse
    {
        $model = $request->user()->userNotifications()->findOrFail($notification);
        $model->update(['read_at' => $model->read_at ?: now('UTC')]);

        return response()->json(['read_at' => $model->read_at?->toIso8601String()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->userNotifications()->whereNull('read_at')->update(['read_at' => now('UTC')]);

        return response()->json(['unread_count' => 0]);
    }
}
