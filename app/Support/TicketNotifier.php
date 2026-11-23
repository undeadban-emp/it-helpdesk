<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicketSubmitted;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as Notify;

/**
 * Decides WHO gets each helpdesk notification.
 * The person who did the action is never notified about it.
 */
class TicketNotifier
{
    public function __construct(private OfficeDirectory $offices) {}

    /** New ticket → dispatchers/admins + technicians who handle that category. */
    public function newTicket(Ticket $ticket, User $author): void
    {
        $technicians = User::where('role', Role::Technician->value)
            ->where(fn ($q) => $q
                ->whereDoesntHave('skills', fn ($s) => $s->where('categories.is_active', true))
                ->orWhereHas('skills', fn ($s) => $s->where('categories.id', $ticket->category_id)))
            ->get();

        $this->send(
            User::dispatchers()->get()->merge($technicians),
            new NewTicketSubmitted($ticket, $this->offices->name($ticket->office_code)),
            $author,
        );
    }

    /**
     * Backjob → same people as a new ticket, plus the technician who did the
     * original repair (so they know their fix came back).
     */
    public function backjob(Ticket $backjob, User $author): void
    {
        $technicians = User::where('role', Role::Technician->value)
            ->where(fn ($q) => $q
                ->whereDoesntHave('skills', fn ($s) => $s->where('categories.is_active', true))
                ->orWhereHas('skills', fn ($s) => $s->where('categories.id', $backjob->category_id)))
            ->get();

        $original = $backjob->backjobOf?->technician;

        $this->send(
            User::dispatchers()->get()->merge($technicians)->push($original),
            new NewTicketSubmitted($backjob, $this->offices->name($backjob->office_code)),
            $author,
        );
    }

    /**
     * Something happened on a ticket → tell the people on the other side:
     * the requester and the assigned technician. If nobody is assigned yet
     * and the requester acted, tell the dispatchers instead.
     */
    public function otherSide(Ticket $ticket, User $actor, Notification $notification): void
    {
        $ticket->loadMissing(['requester', 'technician']);
        $recipients = collect([$ticket->requester, $ticket->technician])->filter();

        if ($ticket->technician === null && $actor->id === $ticket->requester_id) {
            $recipients = $recipients->merge(User::dispatchers()->get());
        }

        $this->send($recipients, $notification, $actor);
    }

    public function dispatchers(Notification $notification, User $actor): void
    {
        $this->send(User::dispatchers()->get(), $notification, $actor);
    }

    private function send(Collection $users, Notification $notification, User $actor): void
    {
        $recipients = $users->filter()->unique('id')->reject(fn (User $u) => $u->id === $actor->id)->values();

        if ($recipients->isNotEmpty()) {
            Notify::send($recipients, $notification);
        }
    }
}
