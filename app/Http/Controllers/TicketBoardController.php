<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketUpdate;
use App\Models\User;
use App\Support\OfficeDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dispatch/admin Ticket Board (replaced the old Live Map): a Kanban of
 * Not yet taken · Acknowledged · On hold · Resolved today, showing who took each ticket,
 * how long it has been in its status, the on-hold reason, and quick assign.
 */
class TicketBoardController extends Controller
{
    /** Cards shown per column; the column header still shows the full count. */
    public const PER_COLUMN = 60;

    public const COLUMNS = ['unassigned', 'acknowledged', 'on_hold', 'resolved_today'];

    public function __invoke(Request $request, OfficeDirectory $offices): Response
    {
        $techId = $request->integer('tech') ?: null;

        $columns = [];
        $counts = [];
        $all = collect();
        foreach (self::COLUMNS as $key) {
            // "Not yet taken" is never filtered by technician (nobody has it).
            $query = $this->column(Ticket::query(), $key)
                ->when($techId && $key !== 'unassigned', fn ($q) => $q->where('assigned_tech_id', $techId));
            $counts[$key] = (clone $query)->count();
            $tickets = $query
                ->with(['category:id,name', 'requester:id,name', 'technician:id,name'])
                ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderBy($key === 'resolved_today' ? 'resolved_at' : 'created_at', $key === 'resolved_today' ? 'desc' : 'asc')
                ->limit(self::PER_COLUMN)
                ->get();
            $columns[$key] = $tickets;
            $all = $all->concat($tickets);
        }

        $lastStatus = $this->lastStatusChanges($all);

        return Inertia::render('dispatch/TicketBoard', [
            'columns' => collect($columns)->map(fn (Collection $tickets) => $tickets
                ->map(fn (Ticket $t) => $this->card($t, $lastStatus->get($t->id), $offices))
                ->values()),
            'counts' => $counts,
            'tech' => $techId,
            'technicians' => $this->workload(),
            'perColumn' => self::PER_COLUMN,
        ]);
    }

    private function column($query, string $key)
    {
        return match ($key) {
            'unassigned' => $query->inPool(),
            'acknowledged' => $query->where('status', TicketStatus::Acknowledged->value),
            'on_hold' => $query->where('status', TicketStatus::OnHold->value),
            'resolved_today' => $query->where('status', TicketStatus::Resolved->value)->where('resolved_at', '>=', today()),
        };
    }

    /** The latest timeline entry that moved each ticket into its current status. */
    private function lastStatusChanges(Collection $tickets): Collection
    {
        if ($tickets->isEmpty()) {
            return collect();
        }
        $byId = $tickets->keyBy('id');

        return TicketUpdate::query()
            ->whereIn('ticket_id', $byId->keys())
            ->whereNotNull('to_status')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'ticket_id', 'body', 'to_status', 'created_at'])
            ->filter(fn (TicketUpdate $u) => $u->to_status === $byId[$u->ticket_id]->status)
            ->keyBy('ticket_id'); // later rows overwrite earlier → latest wins
    }

    private function card(Ticket $t, ?TicketUpdate $since, OfficeDirectory $offices): array
    {
        $sinceAt = $since?->created_at
            ?? match ($t->status) {
                TicketStatus::Resolved => $t->resolved_at,
                TicketStatus::Submitted => $t->created_at,
                default => $t->accepted_at ?? $t->created_at,
            };

        return [
            'ticket_no' => $t->ticket_no,
            'subject' => $t->subject,
            'description' => Str::limit(trim((string) $t->description), 1000),
            'asset_tag' => $t->asset_tag,
            'contact_phone' => $t->contact_phone,
            'due_at' => $t->due_at?->toIso8601String(),
            'findings' => $t->findings,
            'solution' => $t->solution,
            'office' => $offices->name($t->office_code) ?? $t->office_code,
            'category' => $t->category?->name,
            'priority' => ['value' => $t->priority->value, 'label' => $t->priority->label()],
            'status' => ['value' => $t->status->value, 'label' => $t->status->label()],
            'requester' => $t->requester?->name,
            'is_overdue' => $t->isOverdue(),
            'is_backjob' => $t->isBackjob(),
            'created_at' => $t->created_at?->toIso8601String(),
            'status_since' => $sinceAt?->toIso8601String(),
            'hold_reason' => $t->status === TicketStatus::OnHold ? $since?->body : null,
            'taken' => $t->technician ? [
                'id' => $t->technician->id,
                'by' => $t->technician->name,
                'at' => $t->accepted_at?->toIso8601String(),
                'how' => $t->assignment_source === 'dispatcher' ? 'assigned' : 'accepted',
            ] : null,
            'resolved_at' => $t->resolved_at?->toIso8601String(),
            // Minutes from filing to resolved (Resolved today column).
            'total_minutes' => $t->resolved_at && $t->created_at
                ? (int) round($t->created_at->diffInMinutes($t->resolved_at)) : null,
        ];
    }

    /** Each IT staff member with how many tickets they hold right now. */
    private function workload(): array
    {
        $open = Ticket::query()
            ->whereNotNull('assigned_tech_id')
            ->whereIn('status', [TicketStatus::Acknowledged->value, TicketStatus::OnHold->value])
            ->get(['assigned_tech_id', 'status'])
            ->groupBy(fn (Ticket $t) => (int) $t->assigned_tech_id);

        $resolvedToday = Ticket::query()
            ->where('status', TicketStatus::Resolved->value)
            ->where('resolved_at', '>=', today())
            ->whereNotNull('assigned_tech_id')
            ->get(['assigned_tech_id'])
            ->countBy(fn (Ticket $t) => (int) $t->assigned_tech_id);

        // Only technicians take tickets, so only they appear in the workload strip and assign list.
        return User::technicians()->orderBy('name')->get(['id', 'name', 'role', 'max_active_tickets'])
            ->map(function (User $u) use ($open, $resolvedToday) {
                $mine = $open->get($u->id, collect());

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'role' => $u->role->label(),
                    'acknowledged' => $mine->where('status', TicketStatus::Acknowledged)->count(),
                    'on_hold' => $mine->where('status', TicketStatus::OnHold)->count(),
                    'resolved_today' => (int) ($resolvedToday[$u->id] ?? 0),
                    'limit' => $u->max_active_tickets,
                ];
            })->all();
    }
}
