<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\PersonnelRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Support\MobileTicketPresenter;
use App\Support\PersonnelRequestPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Home tab of the Android app: three stat cards, upcoming events and a short ticket list,
 * all decided by role so each user sees what matters to them.
 */
class HomeController extends Controller
{
    public function __construct(private MobileTicketPresenter $tickets, private PersonnelRequestPresenter $requests) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $visible = fn () => Ticket::query()->visibleTo($user);

        [$stats, $listTitle, $list] = match (true) {
            $user->isTechnician() => [
                [
                    $this->stat('active', 'My active jobs', $user->assignedTickets()->where('status', TicketStatus::Acknowledged->value)->count(), "max {$user->max_active_tickets}"),
                    $this->stat('pool', 'Waiting in pool', Ticket::inPool()->count(), 'Accept one'),
                    $this->stat('resolved', 'Done today', $user->assignedTickets()->where('status', TicketStatus::Resolved->value)->whereDate('resolved_at', today())->count(), 'Nice work'),
                ],
                'My active jobs',
                $user->assignedTickets()->open()->with(['category:id,name', 'requester:id,name', 'technician:id,name'])->orderBy('due_at')->limit(5)->get(),
            ],
            $user->canDispatch() => [
                [
                    $this->stat('pool', 'Not yet taken', Ticket::inPool()->count(), 'Unassigned'),
                    $this->stat('active', 'In progress', Ticket::where('status', TicketStatus::Acknowledged->value)->count(), 'Being fixed'),
                    $this->stat('overdue', 'Overdue', Ticket::open()->where('due_at', '<', now())->count(), 'Past due'),
                ],
                'Needs a technician',
                Ticket::inPool()->with(['category:id,name', 'requester:id,name', 'technician:id,name'])
                    ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                    ->orderBy('created_at')->limit(5)->get(),
            ],
            default => [
                [
                    $this->stat('open', 'Open tickets', $visible()->open()->count(), 'In progress'),
                    $this->stat('on_hold', 'On hold', $visible()->where('status', TicketStatus::OnHold->value)->count(), 'Need parts'),
                    $this->stat('resolved', 'Resolved', $visible()->where('status', TicketStatus::Resolved->value)->count(), 'All time'),
                ],
                'My recent tickets',
                $visible()->with(['category:id,name', 'requester:id,name', 'technician:id,name'])->latest('id')->limit(5)->get(),
            ],
        };

        $tab = match (true) {
            $user->canDispatch() => 'upcoming',
            $user->isStaff() => 'assigned',
            default => 'active',
        };
        $upcoming = PersonnelRequest::query()->inTab($tab, $user)
            ->with(['personnel:id', 'requester:id,name', 'category:id,name'])
            ->limit(3)->get();

        return response()->json([
            'stats' => $stats,
            'list_title' => $listTitle,
            'tickets' => $list->map(fn (Ticket $t) => $this->tickets->listItem($t))->values(),
            'upcoming' => $upcoming->map(fn (PersonnelRequest $r) => $this->requests->listItem($r))->values(),
            'pool_count' => $user->isStaff() ? Ticket::inPool()->count() : null,
        ]);
    }

    private function stat(string $key, string $label, int $value, string $hint): array
    {
        return compact('key', 'label', 'value', 'hint');
    }
}
