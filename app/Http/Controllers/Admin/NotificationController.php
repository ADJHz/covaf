<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $activeNotifications = $request->user()
            ->notifications()
            ->whereNull('archived_at');

        $unreadCount = (clone $activeNotifications)->whereNull('read_at')->count();
        $notifications = $activeNotifications
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(
                $validated['per_page'] ?? 20,
                ['*'],
                'page',
                $validated['page'] ?? 1,
            );

        return response()->json([
            'unread_count' => $unreadCount,
            'notifications' => $notifications->getCollection()
                ->map(fn ($notification) => $this->serialize($notification))
                ->values(),
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
                'has_more_pages' => $notifications->hasMorePages(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $unreadCount = $request->user()
            ->notifications()
            ->whereNull('archived_at')
            ->whereNull('read_at')
            ->count();

        return response()->json(['unread_count' => $unreadCount]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $databaseNotification = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->whereNull('archived_at')
            ->firstOrFail();

        $databaseNotification->markAsRead();

        return response()->json([
            'notification' => $this->serialize($databaseNotification->fresh()),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $request->user()
            ->notifications()
            ->whereNull('archived_at')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['updated' => $updated, 'unread_count' => 0]);
    }

    public function archive(Request $request, string $notification): JsonResponse
    {
        $databaseNotification = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->whereNull('archived_at')
            ->firstOrFail();

        $databaseNotification->update(['archived_at' => now()]);

        return response()->json([], Response::HTTP_NO_CONTENT);
    }

    private function serialize(object $notification): array
    {
        $data = is_array($notification->data) ? $notification->data : json_decode((string) $notification->data, true);
        $data = is_array($data) ? $data : [];

        return [
            'id' => (string) $notification->id,
            'title' => Str::limit((string) ($data['title'] ?? 'Notificación'), 120),
            'message' => Str::limit((string) ($data['message'] ?? ''), 500),
            'type' => in_array($data['type'] ?? null, ['info', 'success', 'warning', 'danger'], true)
                ? $data['type']
                : 'info',
            'url' => isset($data['url']) && is_string($data['url'])
                && Str::startsWith($data['url'], '/')
                && ! Str::startsWith($data['url'], '//')
                ? $data['url']
                : null,
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
        ];
    }
}
