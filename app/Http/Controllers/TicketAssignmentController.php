<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAssigned;
use App\Notifications\TicketStatusChanged;
use App\Services\TicketWorkflow;
use App\Support\OfficeDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Phase 3: technicians accept from the pool; dispatchers assign/reassign. */
class TicketAssignmentController extends Controller
{
    public function accept(Request $request, Ticket $ticket, TicketWorkflow $workflow): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isTechnician(), 403); // only technicians take tickets

        if ($error = $workflow->accept($ticket, $user)) {
            return back()->withErrors(['accept' => $error]);
        }

        return to_route('tickets.show', $ticket)->with('success', "You accepted {$ticket->ticket_no}.");
    }

    public function release(Request $request, Ticket $ticket, TicketWorkflow $workflow): RedirectResponse
    {
        $this->authorize('release', $ticket);
        $reason = $request->validate(
            ['reason' => ['required', 'string', 'max:1000']],
            ['reason.required' => 'Please give a reason for releasing this ticket.'],
        )['reason'];

        $workflow->release($ticket, $request->user(), $reason);

        return to_route('tickets.show', $ticket)->with('success', 'Ticket returned to the open pool.');
    }

    public function assign(Request $request, Ticket $ticket, OfficeDirectory $offices): RedirectResponse
    {
        $this->authorize('assign', $ticket);
        $data = $request->validate([
            'technician_id' => ['required', Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'technician'))],
        ], ['technician_id.exists' => 'Choose a technician.']);

        $dispatcher = $request->user();
        $tech = User::findOrFail($data['technician_id']);
        if ($ticket->assigned_tech_id === $tech->id) {
            return back();
        }

        $previous = $ticket->technician;
        $from = $ticket->status;

        DB::transaction(function () use ($ticket, $tech, $dispatcher, $previous, $from) {
            // A new ticket becomes Acknowledged (the tech is coming); On Hold stays On Hold.
            $to = $from === TicketStatus::Submitted ? TicketStatus::Acknowledged : $from;

            $ticket->forceFill([
                'assigned_tech_id' => $tech->id,
                'assignment_source' => 'dispatcher',
                'accepted_at' => now(),
                'status' => $to,
            ])->save();

            $ticket->logUpdate(
                $dispatcher,
                'assigned',
                $previous ? "reassigned from {$previous->name} to {$tech->name}" : "assigned {$tech->name}",
                $from,
                $to,
            );
        });

        if ($tech->id !== $dispatcher->id) {
            $tech->notify(new TicketAssigned($ticket, $dispatcher, $offices->name($ticket->office_code)));
        }
        if ($ticket->requester_id !== $dispatcher->id) {
            $ticket->requester->notify(new TicketStatusChanged($ticket, $dispatcher, "{$tech->name} will handle your ticket."));
        }

        return back()->with('success', "Assigned to {$tech->name}.");
    }
}
