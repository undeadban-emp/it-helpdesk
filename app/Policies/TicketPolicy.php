<?php

namespace App\Policies;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/**
 * Workflow: Submitted → Acknowledged → Resolved, with On Hold (waiting for parts etc.)
 * and Cancelled (withdrawn while still Submitted).
 */
class TicketPolicy
{
    public function view(User $user, Ticket $ticket): bool
    {
        return $user->isStaff() || $ticket->requester_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Requester and IT staff can comment while the ticket is still open. */
    public function comment(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket) && $ticket->status->isOpen();
    }

    /**
     * Work actions (put on hold, resume, resolve): the assigned technician or a dispatcher,
     * once the ticket has been acknowledged.
     */
    public function updateStatus(User $user, Ticket $ticket): bool
    {
        return in_array($ticket->status, [TicketStatus::Acknowledged, TicketStatus::OnHold], true)
            && ($user->canDispatch() || ($user->isStaff() && $ticket->assigned_tech_id === $user->id));
    }

    // ---- Assignment -------------------------------------------------------

    /** Any IT staff can take a ticket from the open pool (it becomes Acknowledged). */
    /** Only technicians accept tickets; admins and dispatchers assign them instead. */
    public function accept(User $user, Ticket $ticket): bool
    {
        return $user->isTechnician() && $ticket->isInPool();
    }

    /** Give the ticket back to the pool before the work is finished. */
    public function release(User $user, Ticket $ticket): bool
    {
        return $ticket->assigned_tech_id !== null
            && $ticket->status->isOpen()
            && ($ticket->assigned_tech_id === $user->id || $user->canDispatch());
    }

    /** Dispatchers/admins assign or reassign at any time while open. */
    public function assign(User $user, Ticket $ticket): bool
    {
        return $user->canDispatch() && $ticket->status->isOpen();
    }

    // ---- Requester actions --------------------------------------------------

    /** On Hold (e.g. waiting for parts): the office reports that the item has arrived. */
    public function itemArrived(User $user, Ticket $ticket): bool
    {
        return ($ticket->requester_id === $user->id || $user->canDispatch())
            && $ticket->status === TicketStatus::OnHold;
    }

    /** Requester withdraws a ticket nobody has taken yet. */
    public function cancel(User $user, Ticket $ticket): bool
    {
        return ($ticket->requester_id === $user->id || $user->canDispatch())
            && $ticket->status === TicketStatus::Submitted;
    }

    /**
     * Backjob: the repair failed again after it was resolved. Allowed for the requester
     * (or a dispatcher) within the backjob window, once per ticket while a backjob is still open.
     */
    public function backjob(User $user, Ticket $ticket): bool
    {
        return ($ticket->requester_id === $user->id || $user->canDispatch())
            && $ticket->backjobDeadline()?->isFuture() === true
            && ! $ticket->backjobs()->open()->exists();
    }
}
