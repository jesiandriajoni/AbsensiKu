<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $notifications = $user->notifications()->latest()->limit(30)->get();

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi berhasil diambil',
            'data' => [
                'unread_count' => $user->unreadNotifications()->count(),
                'items' => $notifications->map(fn (DatabaseNotification $n) => [
                    'id' => $n->id,
                    'type' => class_basename($n->type),
                    'data' => $n->data,
                    'read_at' => $n->read_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
                    'created_at' => $n->created_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
                ]),
            ],
        ]);
    }

    public function markRead(DatabaseNotification $notification): JsonResponse
    {
        $this->authorize('update', $notification);

        $notification->markAsRead();

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi ditandai sudah dibaca',
            'data' => null,
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now('Asia/Jakarta')]);

        return response()->json([
            'success' => true,
            'message' => 'Semua notifikasi ditandai sudah dibaca',
            'data' => null,
        ]);
    }
}
