<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;

/** To a technician when a dispatcher assigns them a ticket. */
class TicketAssigned extends HelpdeskNotification
{
    public function __construct(Ticket $ticket, public User $by, public ?string $officeName = null)
    {
        parent::__construct($ticket);
    }

    protected function kind(): string
    {
        return 'assigned';
    }

    protected function title(object $notifiable): string
    {
        return 'Ticket assigned to you';
    }

    protected function body(object $notifiable): string
    {
        $office = $this->officeName ?? $this->ticket->office_code;

        return "{$this->by->name} assigned you {$this->ticket->ticket_no} ({$this->ticket->priority->label()}) — {$office}: {$this->ticket->subject}.";
    }
}
