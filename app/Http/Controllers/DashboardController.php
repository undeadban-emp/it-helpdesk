<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\OfficeDirectory;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, OfficeDirectory $offices): Response
    {
        $user = $request->user();
        $base = fn () => Ticket::query()->visibleTo($user);

        $stats = [
            'open' => $base()->open()->count(),
            'submitted' => $base()->where('status', TicketStatus::Submitted->value)->count(),
            'in_progress' => $base()->where('status', TicketStatus::Acknowledged->value)->count(),
            'on_hold' => $base()->where('status', TicketStatus::OnHold->value)->count(),
            'overdue' => $base()->open()->where('due_at', '<', now())->count(),
            'resolved_today' => $base()->whereDate('resolved_at', today())->count(),
        ];

        $recent = $base()
            ->with('category:id,name')
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Ticket $t) => [
                'ticket_no' => $t->ticket_no,
                'subject' => $t->subject,
                'office' => $offices->name($t->office_code) ?? $t->office_code,
                'category' => $t->category?->name,
                'status' => ['value' => $t->status->value, 'label' => $t->status->label()],
                'priority' => ['value' => $t->priority->value, 'label' => $t->priority->label()],
                'is_overdue' => $t->isOverdue(),
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'recent' => $recent,
        ]);
    }
}
