<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Support\OfficeDirectory;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Builds helpdesk reports.
 * Admins/dispatchers see everything; technicians only tickets assigned to them.
 * Durations are computed in PHP so the same code works on SQL Server and SQLite.
 */
class ReportService
{
    public function __construct(private OfficeDirectory $offices) {}

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable, office_code?: ?string, category_id?: ?int, technician_id?: ?int}  $f
     */
    public function query(User $viewer, array $f): Builder
    {
        return Ticket::query()
            ->whereBetween('created_at', [$f['from']->startOfDay(), $f['to']->endOfDay()])
            ->when(! $viewer->canDispatch(), fn ($q) => $q->where('assigned_tech_id', $viewer->id))
            ->when($viewer->canDispatch() && ! empty($f['technician_id']), fn ($q) => $q->where('assigned_tech_id', $f['technician_id']))
            ->when(! empty($f['office_code']), fn ($q) => $q->where('office_code', $f['office_code']))
            ->when(! empty($f['category_id']), fn ($q) => $q->where('category_id', $f['category_id']));
    }

    public function build(User $viewer, array $f): array
    {
        $tickets = $this->query($viewer, $f)
            ->get(['id', 'ticket_no', 'office_code', 'category_id', 'priority', 'status', 'assigned_tech_id', 'backjob_of_id',
                'created_at', 'accepted_at', 'resolved_at', 'due_at']);

        $categories = Category::pluck('name', 'id');

        // Backjobs are counted against the technician whose repair failed (the original ticket's technician).
        $backjobsByTech = $this->backjobsByTechnician($f);
        $backjobs = match (true) {
            ! $viewer->canDispatch() => (int) ($backjobsByTech[$viewer->id] ?? 0),
            ! empty($f['technician_id']) => (int) ($backjobsByTech[$f['technician_id']] ?? 0),
            default => (int) $backjobsByTech->sum(),
        };
        $resolvedCount = $tickets->whereNotNull('resolved_at')->count();

        return [
            'summary' => [
                ...$this->summary($tickets),
                'backjobs' => $backjobs,
                'backjob_percent' => $resolvedCount ? round(100 * $backjobs / $resolvedCount, 1) : null,
            ],
            'trend' => $this->trend($tickets, $f['from'], $f['to']),
            'byCategory' => $this->countBy($tickets, fn (Ticket $t) => $categories[$t->category_id] ?? 'Unknown'),
            'byOffice' => array_slice($this->countBy($tickets, fn (Ticket $t) => $this->offices->name($t->office_code) ?? $t->office_code), 0, 10),
            'byStatus' => $this->countBy($tickets, fn (Ticket $t) => $t->status->label()),
            'byPriority' => $this->ordered($tickets, fn (Ticket $t) => $t->priority, TicketPriority::cases()),
            'technicians' => $viewer->canDispatch() ? $this->technicians($tickets, $backjobsByTech) : [],
        ];
    }

    /**
     * Backjobs filed in the period (same office/category filters), counted per technician
     * of the ORIGINAL ticket. Keys are user ids.
     */
    private function backjobsByTechnician(array $f): Collection
    {
        return Ticket::query()
            ->whereNotNull('backjob_of_id')
            ->whereBetween('created_at', [$f['from']->startOfDay(), $f['to']->endOfDay()])
            ->when(! empty($f['office_code']), fn ($q) => $q->where('office_code', $f['office_code']))
            ->when(! empty($f['category_id']), fn ($q) => $q->where('category_id', $f['category_id']))
            ->with('backjobOf:id,assigned_tech_id')
            ->get(['id', 'backjob_of_id'])
            ->map(fn (Ticket $t) => $t->backjobOf?->assigned_tech_id)
            ->filter()
            ->countBy();
    }

    // ------------------------------------------------------------------------

    private function summary(Collection $tickets): array
    {
        $resolved = $tickets->whereNotNull('resolved_at');
        $withDue = $resolved->whereNotNull('due_at');

        return [
            'total' => $tickets->count(),
            'resolved' => $resolved->count(),
            'open' => $tickets->filter(fn (Ticket $t) => $t->status->isOpen())->count(),
            'overdue' => $tickets->filter(fn (Ticket $t) => $t->isOverdue())->count(),
            'cancelled' => $tickets->where('status', TicketStatus::Cancelled)->count(),
            'avg_response_minutes' => $this->avgMinutes($tickets->whereNotNull('accepted_at'), 'created_at', 'accepted_at'),
            'avg_resolution_minutes' => $this->avgMinutes($resolved, 'created_at', 'resolved_at'),
            'sla_percent' => $withDue->isEmpty() ? null
                : round(100 * $withDue->filter(fn (Ticket $t) => $t->resolved_at->lte($t->due_at))->count() / $withDue->count()),
            'on_hold' => $tickets->where('status', TicketStatus::OnHold)->count(),
        ];
    }

    /** Tickets filed per day (or per month for long ranges). */
    private function trend(Collection $tickets, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $monthly = $from->diffInDays($to) > 62;
        $format = $monthly ? 'Y-m' : 'Y-m-d';
        $counts = $tickets->countBy(fn (Ticket $t) => $t->created_at->format($format));

        $period = $monthly
            ? CarbonPeriod::create($from->startOfMonth(), '1 month', $to->startOfMonth())
            : CarbonPeriod::create($from->startOfDay(), '1 day', $to->startOfDay());

        $points = [];
        foreach ($period as $date) {
            $key = $date->format($format);
            $points[] = [
                'key' => $key,
                'label' => $monthly ? $date->format('M Y') : $date->format('M j'),
                'value' => (int) ($counts[$key] ?? 0),
            ];
        }

        return ['unit' => $monthly ? 'month' : 'day', 'points' => $points];
    }

    /** @return list<array{label: string, value: int}> sorted by count, largest first */
    private function countBy(Collection $tickets, callable $key): array
    {
        return $tickets->countBy($key)
            ->sortDesc()
            ->map(fn ($n, $label) => ['label' => (string) $label, 'value' => $n])
            ->values()
            ->all();
    }

    /** Counts in a fixed enum order (keeps zero rows so the scale reads correctly). */
    private function ordered(Collection $tickets, callable $key, array $cases): array
    {
        $counts = $tickets->countBy(fn (Ticket $t) => $key($t)->value);

        return array_map(fn ($case) => ['label' => $case->label(), 'value' => (int) ($counts[$case->value] ?? 0)], $cases);
    }

    private function technicians(Collection $tickets, Collection $backjobsByTech): array
    {
        // Include technicians whose old repairs came back even if they have no tickets in this period.
        $ids = $tickets->pluck('assigned_tech_id')->filter()->merge($backjobsByTech->keys())->map(fn ($id) => (int) $id)->unique();
        $names = User::whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function ($id) use ($tickets, $names, $backjobsByTech) {
            $mine = $tickets->where('assigned_tech_id', $id);
            $resolved = $mine->whereNotNull('resolved_at');
            $withDue = $resolved->whereNotNull('due_at');
            $backjobs = (int) ($backjobsByTech[$id] ?? 0);

            return [
                'backjobs' => $backjobs,
                'backjob_percent' => $resolved->count() ? round(100 * $backjobs / $resolved->count(), 1) : null,
                'id' => (int) $id,
                'name' => $names[$id] ?? 'Unknown',
                'assigned' => $mine->count(),
                'resolved' => $resolved->count(),
                'open' => $mine->filter(fn (Ticket $t) => $t->status->isOpen())->count(),
                'avg_response_minutes' => $this->avgMinutes($mine->whereNotNull('accepted_at'), 'created_at', 'accepted_at'),
                'avg_resolution_minutes' => $this->avgMinutes($resolved, 'created_at', 'resolved_at'),
                'sla_percent' => $withDue->isEmpty() ? null
                    : round(100 * $withDue->filter(fn (Ticket $t) => $t->resolved_at->lte($t->due_at))->count() / $withDue->count()),
            ];
        })->sortByDesc('resolved')->values()->all();
    }

    private function avgMinutes(Collection $rows, string $start, string $end): ?int
    {
        $durations = $rows
            ->filter(fn ($r) => $r->{$start} && $r->{$end})
            ->map(fn ($r) => max(0, $r->{$start}->diffInSeconds($r->{$end}, false)));

        return $durations->isEmpty() ? null : (int) round($durations->avg() / 60);
    }
}
