<?php

namespace App\Http\Middleware;

use App\Enums\PersonnelRequestStatus;
use App\Models\PersonnelRequest;
use App\Models\Ticket;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');
        $user = $request->user();
        $isStaff = (bool) $user?->isStaff();

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $user,
                'role' => $user?->role?->value,
                'is_staff' => $isStaff,
                'is_admin' => (bool) $user?->isAdmin(),
                'is_technician' => (bool) $user?->isTechnician(),
                'can_dispatch' => (bool) $user?->canDispatch(),
            ],
            // Drives the background location reporter in the layout (IT staff only).
            'pool_count' => $isStaff ? fn () => Ticket::inPool()->count() : null,
            // Personnel requests waiting for approval (sidebar badge for dispatchers).
            'personnel_pending_count' => $user?->canDispatch()
                ? fn () => PersonnelRequest::where('status', PersonnelRequestStatus::Pending->value)->count()
                : null,
            'notifications_unread' => $user ? fn () => $user->unreadNotifications()->count() : 0,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
        ]);
    }
}
