<?php

namespace App\Notifications;

use App\Models\PersonnelRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for personnel request notifications. Same shape as HelpdeskNotification
 * (kind/title/body/url) so the web bell and the app show them in the same list.
 */
abstract class PersonnelRequestNotification extends Notification
{
    use Queueable;

    public function __construct(public PersonnelRequest $request) {}

    abstract protected function title(object $notifiable): string;

    abstract protected function body(object $notifiable): string;

    protected function kind(): string
    {
        return 'event';
    }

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
            'request_no' => $this->request->request_no,
            'url' => route('personnel-requests.show', $this->request, false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("[{$this->request->request_no}] {$this->title($notifiable)}")
            ->greeting("Hello {$notifiable->name},")
            ->line($this->body($notifiable))
            ->action('Open request', route('personnel-requests.show', $this->request));
    }

    protected function when(): string
    {
        $r = $this->request;
        $sameDay = $r->starts_at->isSameDay($r->ends_at);

        return $r->starts_at->format('M j, Y g:i A').' – '.$r->ends_at->format($sameDay ? 'g:i A' : 'M j, Y g:i A');
    }
}
