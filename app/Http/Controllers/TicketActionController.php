<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Http\Requests\BackjobRequest;
use App\Http\Requests\UpdateTicketStatusRequest;
use App\Models\Ticket;
use App\Services\TicketWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Status changes and comments on an existing ticket. */
class TicketActionController extends Controller
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function comment(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('comment', $ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);

        $this->workflow->comment($ticket, $request->user(), $data['body']);

        return back()->with('success', 'Comment added.');
    }

    /** Technician: put on hold / resume / resolve (with issue + solution). */
    public function status(UpdateTicketStatusRequest $request, Ticket $ticket): RedirectResponse
    {
        return back()->with('success', $this->workflow->applyStatus($ticket, $request->user(), $request->validated()));
    }

    /** Office: the part/item the technician was waiting for has arrived. */
    public function itemArrived(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('itemArrived', $ticket);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->workflow->itemArrived($ticket, $request->user(), $note);

        return back()->with('success', 'Thanks! The technician has been notified that the item arrived.');
    }

    public function cancel(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('cancel', $ticket);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? 'Cancelled by requester.';
        $this->workflow->transition($ticket, $request->user(), TicketStatus::Cancelled, $note);

        return back()->with('success', 'Ticket cancelled.');
    }

    /** The repair failed again after it was resolved: file a linked backjob ticket. */
    public function backjob(BackjobRequest $request, Ticket $ticket): RedirectResponse
    {
        $backjob = $this->workflow->backjob($ticket, $request->user(), $request->validated('reason'), $request->file('attachments', []));

        return to_route('tickets.show', $backjob)->with('success', "Backjob {$backjob->ticket_no} filed. IT has been notified.");
    }
}
