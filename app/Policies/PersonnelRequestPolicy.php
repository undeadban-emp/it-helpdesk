<?php

namespace App\Policies;

use App\Enums\PersonnelRequestStatus as S;
use App\Models\PersonnelRequest;
use App\Models\User;

class PersonnelRequestPolicy
{
    public function view(User $user, PersonnelRequest $request): bool
    {
        return $user->isStaff() || $request->requester_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function comment(User $user, PersonnelRequest $request): bool
    {
        return $this->view($user, $request)
            && in_array($request->status, [S::Pending, S::Approved, S::Assigned], true);
    }

    /** Approve or decline. */
    public function decide(User $user, PersonnelRequest $request): bool
    {
        return $user->canDispatch() && $request->status === S::Pending;
    }

    public function assign(User $user, PersonnelRequest $request): bool
    {
        return $user->canDispatch()
            && in_array($request->status, [S::Approved, S::Assigned], true)
            && ! $request->hasEnded();
    }

    /** Assigned personnel (or a dispatcher) mark the event done. */
    public function complete(User $user, PersonnelRequest $request): bool
    {
        return $request->status === S::Assigned
            && ($user->canDispatch() || $request->isAssignedTo($user));
    }

    /** Withdraw before the event starts. */
    public function cancel(User $user, PersonnelRequest $request): bool
    {
        return ($request->requester_id === $user->id || $user->canDispatch())
            && in_array($request->status, [S::Pending, S::Approved, S::Assigned], true)
            && ! $request->hasStarted();
    }
}
