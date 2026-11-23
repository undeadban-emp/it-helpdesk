<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\OfficeDirectory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Technician's own screen: my jobs and the open pool. */
class TechnicianController extends Controller
{
    public function jobs(Request $request, OfficeDirectory $offices): Response
    {
        $user = $request->user();
        // Skills on hidden categories (e.g. replaced by Accomplishment categories) don't count.
        $skillIds = $user->skills()->where('categories.is_active', true)->pluck('categories.id');

        $present = fn (Ticket $t) => [
            'ticket_no' => $t->ticket_no,
            'subject' => $t->subject,
            'office' => $offices->name($t->office_code) ?? $t->office_code,
            'category' => $t->category?->name,
            'priority' => ['value' => $t->priority->value, 'label' => $t->priority->label()],
            'status' => ['value' => $t->status->value, 'label' => $t->status->label()],
            'requester' => $t->requester?->name,
            'is_overdue' => $t->isOverdue(),
            'due_at' => $t->due_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];

        // Technicians with no skills set see every category.
        $pool = Ticket::inPool()
            ->with(['category:id,name', 'requester:id,name'])
            ->when($skillIds->isNotEmpty(), fn ($q) => $q->whereIn('category_id', $skillIds))
            ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderBy('created_at')
            ->get()
            ->map($present);

        $mine = $user->assignedTickets()
            ->open()
            ->with(['category:id,name', 'requester:id,name'])
            ->orderBy('due_at')
            ->get()
            ->map($present);

        return Inertia::render('tech/Jobs', [
            'pool' => $pool,
            'mine' => $mine,
            'limit' => $user->max_active_tickets,
            'filteredBySkills' => $skillIds->isNotEmpty(),
        ]);
    }
}
