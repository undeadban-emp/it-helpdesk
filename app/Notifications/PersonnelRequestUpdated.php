<?php

namespace App\Notifications;

use App\Models\PersonnelRequest;
use App\Models\User;

/** Comment, cancellation or completion: told to the other side. */
class PersonnelRequestUpdated extends PersonnelRequestNotification
{
    public function __construct(PersonnelRequest $request, public User $by, public string $what, public ?string $text = null)
    {
        parent::__construct($request);
    }

    protected function kind(): string
    {
        return match ($this->what) {
            'comment' => 'comment',
            'completed' => 'resolved',
            default => 'status',
        };
    }

    protected function title(object $notifiable): string
    {
        return match ($this->what) {
            'comment' => 'New comment on '.$this->request->request_no,
            'completed' => 'Event marked completed',
            'cancelled' => 'Personnel request cancelled',
            default => 'Personnel request updated',
        };
    }

    protected function body(object $notifiable): string
    {
        $r = $this->request;
        $base = match ($this->what) {
            'comment' => "{$this->by->name} on \"{$r->title}\"",
            'completed' => "{$this->by->name} marked \"{$r->title}\" as completed",
            'cancelled' => "{$this->by->name} cancelled \"{$r->title}\" ({$this->when()})",
            default => "{$this->by->name} updated \"{$r->title}\"",
        };

        return $this->text ? "{$base}: {$this->text}" : "{$base}.";
    }
}
