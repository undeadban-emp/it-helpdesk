<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for every helpdesk notification.
 *  - Always stored in the database → shows in the 🔔 bell for office staff, techs and admins.
 *  - Also emailed when the person has an email address.
 */
abstract class HelpdeskNotification extends Notification
{
    use Queueable;

    public function __construct(public Ticket $ticket) {}

    /** Short headline, e.g. "Ticket accepted". */
    abstract protected function title(object $notifiable): string;

    /** One or two sentences of detail. */
    abstract protected function body(object $notifiable): string;

    /** Icon key for the bell list: new | assigned | status | comment | trip | released | resolved. */
    abstract protected function kind(): string;

    public function via(object $notifiable): array
    {
        return empty($notifiable->email) ? ['database'] : ['database', 'mail'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'title' => $this->title($notifiable),
            'body' => $this->body($notifiable),
            'ticket_no' => $this->ticket->ticket_no,
            'url' => route('tickets.show', $this->ticket, false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("[{$this->ticket->ticket_no}] {$this->title($notifiable)}")
            ->greeting("Hello {$notifiable->name},")
            ->line($this->body($notifiable))
            ->action('Open ticket', route('tickets.show', $this->ticket));
    }
}
