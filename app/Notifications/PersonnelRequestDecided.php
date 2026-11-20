<?php

namespace App\Notifications;

use App\Enums\PersonnelRequestStatus;
use App\Models\PersonnelRequest;
use App\Models\User;

/** To the requester when their request is approved or declined. */
class PersonnelRequestDecided extends PersonnelRequestNotification
{
    public function __construct(PersonnelRequest $request, public User $by, public ?string $note = null)
    {
        parent::__construct($request);
    }

    protected function kind(): string
    {
        return $this->request->status === PersonnelRequestStatus::Declined ? 'status' : 'resolved';
    }

    protected function title(object $notifiable): string
    {
        return $this->request->status === PersonnelRequestStatus::Declined
            ? 'Personnel request declined'
            : 'Personnel request approved';
    }

    protected function body(object $notifiable): string
    {
        $verb = $this->request->status === PersonnelRequestStatus::Declined ? 'declined' : 'approved';
        $text = "{$this->by->name} {$verb} your request \"{$this->request->title}\" ({$this->when()}).";

        return $this->note ? "{$text} Note: {$this->note}" : $text;
    }
}
