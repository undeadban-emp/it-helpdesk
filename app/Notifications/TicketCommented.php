<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Str;

/** New comment on a ticket you're involved in. */
class TicketCommented extends HelpdeskNotification
{
    public function __construct(Ticket $ticket, public User $by, public string $comment)
    {
        parent::__construct($ticket);
    }

    protected function kind(): string
    {
        return 'comment';
    }

    protected function title(object $notifiable): string
    {
        return "New comment from {$this->by->name}";
    }

    protected function body(object $notifiable): string
    {
        return "{$this->ticket->ticket_no}: “".Str::limit($this->comment, 140).'”';
    }
}
