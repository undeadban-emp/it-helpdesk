<?php

namespace App\Notifications;

use App\Models\Ticket;

/** To dispatchers/admins and technicians when an office files a ticket. */
class NewTicketSubmitted extends HelpdeskNotification
{
    public function __construct(Ticket $ticket, public ?string $officeName = null)
    {
        parent::__construct($ticket);
    }

    protected function kind(): string
    {
        return 'new';
    }

    protected function title(object $notifiable): string
    {
        return $this->ticket->isBackjob()
            ? 'Backjob requested'
            : "New {$this->ticket->priority->label()} ticket";
    }

    protected function body(object $notifiable): string
    {
        $office = $this->officeName ?? $this->ticket->office_code;

        if ($this->ticket->isBackjob()) {
            $original = $this->ticket->backjobOf;
            $by = $original?->technician ? " (repaired by {$original->technician->name})" : '';

            return "{$office}: the repair for {$original?->ticket_no}{$by} failed again — {$this->ticket->description}";
        }

        return "{$office}: {$this->ticket->subject} ({$this->ticket->category?->name}).";
    }
}
