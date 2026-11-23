<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Support\MobileTicketPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** IT staff screen in the Android app: my jobs and the open pool. */
class TechnicianController extends Controller
{
    public function __construct(private MobileTicketPresenter $present) {}

    public function jobs(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isTechnician(), 403);
        // Skills on hidden categories (e.g. replaced by Accomplishment categories) don't count.
        $skillIds = $user->skills()->where('categories.is_active', true)->pluck('categories.id');

        // Technicians with no skills set see every category.
        $pool = Ticket::inPool()
            ->with(['category:id,name', 'requester:id,name'])
            ->when($skillIds->isNotEmpty(), fn ($q) => $q->whereIn('category_id', $skillIds))
            ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderBy('created_at')
            ->get();

        $mine = $user->assignedTickets()
            ->open()
            ->with(['category:id,name', 'requester:id,name', 'technician:id,name'])
            ->orderBy('due_at')
            ->get();

        return response()->json([
            'mine' => $mine->map(fn (Ticket $t) => $this->present->listItem($t))->values(),
            'pool' => $pool->map(fn (Ticket $t) => $this->present->listItem($t))->values(),
            'limit' => $user->max_active_tickets,
            'filtered_by_skills' => $skillIds->isNotEmpty(),
        ]);
    }
}
