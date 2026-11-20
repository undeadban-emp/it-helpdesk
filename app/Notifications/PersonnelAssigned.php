<?php

namespace App\Notifications;

use App\Models\PersonnelRequest;
use App\Models\User;

/** To an IT staff member assigned to an event (and to the requester as a summary). */
class PersonnelAssigned extends PersonnelRequestNotification
{
    /** @param  list<string>  $names  everyone assigned, used for the requester's message */
    public function __construct(PersonnelRequest $request, public User $by, public bool $forRequester = false, public array $names = [])
    {
        parent::__construct($request);
    }

    protected function kind(): string
    {
        return 'assigned';
    }

    protected function title(object $notifiable): string
    {
        return $this->forRequester ? 'Personnel assigned to your event' : 'You are assigned to an event';
    }

    protected function body(object $notifiable): string
    {
        $r = $this->request;
        if ($this->forRequester) {
            return implode(', ', $this->names)." will assist at \"{$r->title}\" ({$this->when()}).";
        }

        return "{$this->by->name} assigned you to \"{$r->title}\" at {$r->venue}, {$this->when()}.";
    }
}
