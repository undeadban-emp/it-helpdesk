<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Requests\StoreTicketRequest;
use App\Models\Category;
use App\Services\CategorySync;
use App\Services\TicketWorkflow;
use App\Support\TicketNotifier;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketUpdate;
use App\Models\User;
use App\Notifications\NewTicketSubmitted;
use App\Support\OfficeDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function __construct(private OfficeDirectory $offices) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->validate([
            'status' => ['nullable', 'string'],
            'priority' => ['nullable', 'string'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'open';

        $tickets = Ticket::query()
            ->visibleTo($user)
            ->with(['category:id,name', 'requester:id,name', 'technician:id,name'])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->open()->where('due_at', '<', now()))
            ->when($status === 'backjob', fn ($q) => $q->whereNotNull('backjob_of_id'))
            ->when(TicketStatus::tryFrom($status), fn ($q, TicketStatus $s) => $q->where('status', $s->value))
            ->when(TicketPriority::tryFrom($filters['priority'] ?? ''), fn ($q, $p) => $q->where('priority', $p->value))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('ticket_no', 'like', "%{$term}%")
                ->orWhere('subject', 'like', "%{$term}%")
                ->orWhere('asset_tag', 'like', "%{$term}%")))
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Ticket $t) => $this->listItem($t));

        return Inertia::render('tickets/Index', [
            'tickets' => $tickets,
            'filters' => ['status' => $status, 'priority' => $filters['priority'] ?? '', 'q' => $filters['q'] ?? ''],
            'statuses' => TicketStatus::options(),
            'priorities' => TicketPriority::options(),
        ]);
    }

    public function create(Request $request, CategorySync $categories): Response
    {
        // Categories come from Accomplishment (is_online = 1); refresh them at most every 10 minutes.
        $categories->syncIfStale();

        return Inertia::render('tickets/Create', [
            'offices' => $this->offices->all(),
            'categories' => Category::active()->forTickets()->get(['id', 'name', 'description', 'default_priority']),
            'priorities' => TicketPriority::options(),
            'defaults' => [
                'office_code' => $request->user()->office_code,
                'contact_phone' => $request->user()->phone,
            ],
            // Office users can only file for their own office.
            'officeLocked' => ! $request->user()->isStaff(),
        ]);
    }

    public function store(StoreTicketRequest $request, TicketWorkflow $workflow): RedirectResponse
    {
        $ticket = $workflow->create($request->user(), $request->validated(), $request->file('attachments', []));

        return to_route('tickets.show', $ticket)->with('success', "Ticket {$ticket->ticket_no} submitted.");
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        $this->authorize('view', $ticket);
        $user = $request->user();

        $ticket->load(['category:id,name', 'requester:id,name,username,email,phone', 'technician:id,name,phone',
            'updates.user:id,name,role', 'attachments']);

        return Inertia::render('tickets/Show', [
            'ticket' => [
                ...$this->listItem($ticket),
                'description' => $ticket->description,
                'asset_tag' => $ticket->asset_tag,
                'contact_phone' => $ticket->contact_phone,
                'requester' => $ticket->requester->only(['id', 'name', 'username', 'email', 'phone']),
                'technician' => $ticket->technician?->only(['id', 'name', 'phone']),
                'resolved_at' => $ticket->resolved_at?->toIso8601String(),
                // Resolution report written by the technician when resolving.
                'findings' => $ticket->findings,
                'solution' => $ticket->solution,
                ...self::backjobInfo($ticket),
                'attachments' => $ticket->attachments->map(fn (TicketAttachment $a) => [
                    'id' => $a->id,
                    'name' => $a->original_name,
                    'is_image' => $a->isImage(),
                    'url' => route('tickets.attachments.show', [$ticket, $a]),
                ]),
                'timeline' => $ticket->updates->map(fn (TicketUpdate $u) => [
                    'id' => $u->id,
                    'type' => $u->type,
                    'body' => $u->body,
                    'from' => $u->from_status?->label(),
                    'to' => $u->to_status?->label(),
                    'to_value' => $u->to_status?->value,
                    'user' => $u->user ? ['name' => $u->user->name, 'is_staff' => $u->user->isStaff()] : null,
                    'at' => $u->created_at?->toIso8601String(),
                ]),
            ],
            'can' => [
                'comment' => $user->can('comment', $ticket),
                'updateStatus' => $user->can('updateStatus', $ticket),
                'cancel' => $user->can('cancel', $ticket),
                'accept' => $user->can('accept', $ticket),
                'release' => $user->can('release', $ticket),
                'assign' => $user->can('assign', $ticket),
                'itemArrived' => $user->can('itemArrived', $ticket),
                'backjob' => $user->can('backjob', $ticket),
            ],
            'technicians' => $user->can('assign', $ticket) ? $this->assignableTechnicians() : [],
            // IT staff: is it recorded in the Accomplishment system? (written when resolved)
            'accomplishment' => $user->isStaff()
                ? ['id' => $ticket->accomplishment_id, 'error' => $ticket->accomplishment_error]
                : null,
        ]);
    }

    private function assignableTechnicians(): array
    {
        return User::technicians()
            ->withCount(['assignedTickets as open_tickets_count' => fn ($q) => $q->open()])
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'max_active_tickets'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'role' => $u->role->label(),
                'open_tickets' => $u->open_tickets_count,
                'limit' => $u->max_active_tickets,
            ])->all();
    }

    /** Attachments are stored privately and only streamed to people who can view the ticket. */
    public function attachment(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        $this->authorize('view', $ticket);
        abort_unless($attachment->ticket_id === $ticket->id, 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name);
    }

    private function listItem(Ticket $t): array
    {
        return [
            'id' => $t->id,
            'ticket_no' => $t->ticket_no,
            'subject' => $t->subject,
            'office' => $this->offices->name($t->office_code) ?? $t->office_code,
            'category' => $t->category?->name,
            'priority' => ['value' => $t->priority->value, 'label' => $t->priority->label()],
            'status' => ['value' => $t->status->value, 'label' => $t->status->label()],
            'requester' => $t->requester?->name,
            'technician' => $t->technician?->name,
            'is_overdue' => $t->isOverdue(),
            'is_backjob' => $t->isBackjob(),
            'due_at' => $t->due_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    /** Links between a backjob and its original ticket, plus the requester's backjob window. */
    public static function backjobInfo(Ticket $ticket): array
    {
        $ticket->loadMissing(['backjobOf:id,ticket_no,subject,assigned_tech_id,resolved_at', 'backjobOf.technician:id,name', 'backjobs:id,ticket_no,status,backjob_of_id,created_at']);
        $deadline = $ticket->backjobDeadline();

        return [
            'backjob_of' => $ticket->backjobOf ? [
                'ticket_no' => $ticket->backjobOf->ticket_no,
                'subject' => $ticket->backjobOf->subject,
                'technician' => $ticket->backjobOf->technician?->name,
                'resolved_at' => $ticket->backjobOf->resolved_at?->toIso8601String(),
            ] : null,
            'backjobs' => $ticket->backjobs->map(fn (Ticket $b) => [
                'ticket_no' => $b->ticket_no,
                'status' => ['value' => $b->status->value, 'label' => $b->status->label()],
                'created_at' => $b->created_at?->toIso8601String(),
            ])->values(),
            // Shown only while it is still possible to request one.
            'backjob_until' => $deadline?->isFuture() ? $deadline->toIso8601String() : null,
            'backjob_days' => config('helpdesk.backjob_days'),
        ];
    }
}
