<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackjobRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketStatusRequest;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Services\TicketWorkflow;
use App\Support\MobileTicketPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tickets for the Android app. Every action returns the refreshed ticket. */
class TicketController extends Controller
{
    public function __construct(private MobileTicketPresenter $present, private TicketWorkflow $workflow) {}

    /** ?status=open|overdue|all|<status value>&q=...&page=N */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'open';

        $tickets = Ticket::query()
            ->visibleTo($request->user())
            ->with(['category:id,name', 'requester:id,name', 'technician:id,name'])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->open()->where('due_at', '<', now()))
            ->when($status === 'backjob', fn ($q) => $q->whereNotNull('backjob_of_id'))
            // Home cards for technicians: "My active jobs" and "Done today".
            ->when($status === 'mine', fn ($q) => $q->where('assigned_tech_id', $request->user()->id)
                ->where('status', TicketStatus::Acknowledged->value))
            ->when($status === 'resolved_today', fn ($q) => $q->where('assigned_tech_id', $request->user()->id)
                ->where('status', TicketStatus::Resolved->value)->whereDate('resolved_at', today()))
            ->when(TicketStatus::tryFrom($status), fn ($q, TicketStatus $s) => $q->where('status', $s->value))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('ticket_no', 'like', "%{$term}%")
                ->orWhere('subject', 'like', "%{$term}%")
                ->orWhere('asset_tag', 'like', "%{$term}%")))
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'data' => $tickets->getCollection()->map(fn (Ticket $t) => $this->present->listItem($t))->values(),
            'current_page' => $tickets->currentPage(),
            'last_page' => $tickets->lastPage(),
            'total' => $tickets->total(),
        ]);
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $ticket = $this->workflow->create($request->user(), $request->validated(), $request->file('attachments', []));

        return $this->respond($request, $ticket, "Ticket {$ticket->ticket_no} submitted.", 201);
    }

    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        return response()->json(['ticket' => $this->present->detail($ticket, $request->user())]);
    }

    public function attachment(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        $this->authorize('view', $ticket);
        abort_unless($attachment->ticket_id === $ticket->id, 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name);
    }

    // ---- Actions -----------------------------------------------------------

    public function comment(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('comment', $ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);
        $this->workflow->comment($ticket, $request->user(), $data['body']);

        return $this->respond($request, $ticket, 'Comment added.');
    }

    /** Technician: put on hold / resume / resolve (with issue + solution). */
    public function status(UpdateTicketStatusRequest $request, Ticket $ticket): JsonResponse
    {
        $message = $this->workflow->applyStatus($ticket, $request->user(), $request->validated());

        return $this->respond($request, $ticket, $message);
    }

    /** Office: the part/item the technician was waiting for has arrived. */
    public function itemArrived(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('itemArrived', $ticket);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->itemArrived($ticket, $request->user(), $note);

        return $this->respond($request, $ticket, 'Thanks! The technician has been notified that the item arrived.');
    }

    public function cancel(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('cancel', $ticket);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? 'Cancelled by requester.';
        $this->workflow->transition($ticket, $request->user(), TicketStatus::Cancelled, $note);

        return $this->respond($request, $ticket, 'Ticket cancelled.');
    }

    /** Returns the NEW backjob ticket. */
    public function backjob(BackjobRequest $request, Ticket $ticket): JsonResponse
    {
        $backjob = $this->workflow->backjob($ticket, $request->user(), $request->validated('reason'), $request->file('attachments', []));

        return $this->respond($request, $backjob, "Backjob {$backjob->ticket_no} filed. IT has been notified.", 201);
    }

    public function accept(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless($request->user()->isTechnician(), 403); // only technicians take tickets

        if ($error = $this->workflow->accept($ticket, $request->user())) {
            return response()->json(['message' => $error, 'errors' => ['accept' => [$error]]], 422);
        }

        return $this->respond($request, $ticket, "You accepted {$ticket->ticket_no}.");
    }

    public function release(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('release', $ticket);
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:1000']],
            ['reason.required' => 'Please give a reason for releasing this ticket.'],
        )['reason'];
        $this->workflow->release($ticket, $request->user(), $reason);

        return $this->respond($request, $ticket, 'Ticket returned to the open pool.');
    }

    private function respond(Request $request, Ticket $ticket, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'ticket' => $this->present->detail($ticket->refresh(), $request->user()),
        ], $status);
    }
}
