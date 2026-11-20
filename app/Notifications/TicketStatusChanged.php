<?php

namespace App\Notifications;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/** Whenever someone else changes a ticket's status (sent to the other side). */
class TicketStatusChanged extends HelpdeskNotification
{
    public function __construct(Ticket $ticket, public ?User $by = null, public ?string $note = null)
    {
        parent::__construct($ticket);
    }

    protected function kind(): string
    {
        return match ($this->ticket->status) {
            TicketStatus::Resolved => 'resolved',
            TicketStatus::Acknowledged => 'assigned',
            default => 'status',
        };
    }

    protected function title(object $notifiable): string
    {
        return match ($this->ticket->status) {
            TicketStatus::Acknowledged => $notifiable->isStaff() ? 'Ticket back in progress' : 'Technician is coming',
            TicketStatus::OnHold => 'Ticket on hold',
            TicketStatus::Resolved => 'Ticket resolved',
            TicketStatus::Cancelled => 'Ticket cancelled',
            default => "Status: {$this->ticket->status->label()}",
        };
    }

    protected function body(object $notifiable): string
    {
        $text = "{$this->ticket->ticket_no} · {$this->ticket->subject} is now {$this->ticket->status->label()}"
            .($this->by ? " (by {$this->by->name})." : '.');

        return $this->note ? "{$text} {$this->note}" : $text;
    }
}
