<?php

namespace App\Notifications;

use App\Models\PersonnelRequest;

/** To dispatchers/admins when an office submits a personnel request. */
class PersonnelRequestSubmitted extends PersonnelRequestNotification
{
    public function __construct(PersonnelRequest $request, public ?string $officeName = null)
    {
        parent::__construct($request);
    }

    protected function kind(): string
    {
        return 'new';
    }

    protected function title(object $notifiable): string
    {
        return 'New personnel request';
    }

    protected function body(object $notifiable): string
    {
        $r = $this->request;
        $office = $this->officeName ?? $r->office_code;

        return "{$office} requests {$r->personnel_count} IT personnel for \"{$r->title}\" at {$r->venue}, {$this->when()}. Please approve or decline.";
    }
}
