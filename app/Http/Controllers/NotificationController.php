<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** In-app notifications (the 🔔 bell) for every user type. */
class NotificationController extends Controller
{
    /** Polled by the bell every few seconds. */
    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();

        // Fingerprint of the tickets this user can see. When it changes (new ticket,
        // accepted, status/comment…), open pages reload their data automatically.
        $stats = Ticket::query()->visibleTo($user)
            ->selectRaw('COUNT(*) as total, MAX(updated_at) as last_change')
            ->toBase()
            ->first();

        return response()->json([
            'version' => ($stats->total ?? 0).'|'.($stats->last_change ?? ''),
            'unread' => $user->unreadNotifications()->count(),
            // notifications() is already ordered newest-first; adding latest() again
            // makes SQL Server reject the query ("column specified more than once in ORDER BY").
            'items' => $user->notifications()->limit(15)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'kind' => $n->data['kind'] ?? 'status',
                'title' => $n->data['title'] ?? 'Notification',
                'body' => $n->data['body'] ?? '',
                'ticket_no' => $n->data['ticket_no'] ?? null,
                'read' => $n->read_at !== null,
                'at' => $n->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /** Mark as read and jump to the ticket. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        // Only follow internal links.
        return is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')
            ? redirect($url)
            : to_route('dashboard');
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['unread' => 0]) : back();
    }
}
