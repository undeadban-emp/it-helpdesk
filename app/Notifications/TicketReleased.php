<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;

/** To dispatchers when a technician gives a ticket back to the pool. */
class TicketReleased extends HelpdeskNotification
{
    public function __construct(Ticket $ticket, public User $by, public string $reason)
    {
        parent::__construct($ticket);
    }

    protected function kind(): string
    {
        return 'released';
    }

    protected function title(object $notifiable): string
    {
        return 'Ticket back in the pool';
    }

    protected function body(object $notifiable): string
    {
        return "{$this->by->name} released {$this->ticket->ticket_no} ({$this->ticket->subject}). Reason: {$this->reason}";
    }
}
