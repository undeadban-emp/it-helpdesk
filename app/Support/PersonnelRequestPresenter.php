<?php

namespace App\Support;

use App\Models\PersonnelRequest;
use App\Models\PersonnelRequestUpdate;
use App\Models\User;
use App\Services\PersonnelRequestWorkflow;

/** Shapes personnel requests as arrays for the Vue pages and the mobile API. */
class PersonnelRequestPresenter
{
    public function __construct(private OfficeDirectory $offices, private PersonnelRequestWorkflow $workflow) {}

    public function listItem(PersonnelRequest $r): array
    {
        return [
            'id' => $r->id,
            'request_no' => $r->request_no,
            'title' => $r->title,
            'event_type' => ['value' => $r->category_id !== null ? (string) $r->category_id : $r->event_type, 'label' => $r->eventTypeLabel()],
            'office' => $this->offices->name($r->office_code) ?? $r->office_code,
            'venue' => $r->venue,
            'starts_at' => $r->starts_at?->toIso8601String(),
            'ends_at' => $r->ends_at?->toIso8601String(),
            'personnel_count' => $r->personnel_count,
            'assigned_count' => $r->relationLoaded('personnel') ? $r->personnel->count() : null,
            'status' => ['value' => $r->status->value, 'label' => $r->status->label()],
            'requester' => $r->requester?->name,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    /** @param  string  $memoRoute  route name that streams the memo (web or API) */
    public function detail(PersonnelRequest $r, User $viewer, string $memoRoute): array
    {
        $r->load(['requester:id,name,username,email,phone', 'decider:id,name', 'personnel:id,name,phone', 'updates.user:id,name,role', 'category:id,name']);
        $canAssign = $viewer->can('assign', $r);

        return [
            ...$this->listItem($r),
            'roles_needed' => PersonnelRequestOptions::labels(PersonnelRequestOptions::ROLES, $r->roles_needed),
            'equipment' => PersonnelRequestOptions::labels(PersonnelRequestOptions::EQUIPMENT, $r->equipment),
            'equipment_other' => $r->equipment_other,
            'purpose' => $r->purpose,
            'contact_name' => $r->contact_name,
            'contact_phone' => $r->contact_phone,
            'requester' => $r->requester->only(['id', 'name', 'username', 'email', 'phone']),
            'decision' => $r->decided_at ? [
                'by' => $r->decider?->name,
                'at' => $r->decided_at->toIso8601String(),
                'note' => $r->decision_note,
            ] : null,
            'completed_at' => $r->completed_at?->toIso8601String(),
            'memo' => $r->memo_path ? ['name' => $r->memo_original_name, 'url' => route($memoRoute, $r)] : null,
            'personnel' => $r->personnel->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'phone' => $u->phone,
                // IT staff only: recorded in Accomplishment when the request is completed.
                'accomplishment' => $viewer->isStaff()
                    ? ['id' => $u->pivot->accomplishment_id, 'error' => $u->pivot->accomplishment_error]
                    : null,
            ])->values(),
            'timeline' => $r->updates->map(fn (PersonnelRequestUpdate $u) => [
                'id' => $u->id,
                'type' => $u->type,
                'body' => $u->body,
                'from' => $u->from_status?->label(),
                'to' => $u->to_status?->label(),
                'to_value' => $u->to_status?->value,
                'user' => $u->user ? ['name' => $u->user->name, 'is_staff' => $u->user->isStaff()] : null,
                'at' => $u->created_at?->toIso8601String(),
            ])->values(),
            'can' => [
                'comment' => $viewer->can('comment', $r),
                'decide' => $viewer->can('decide', $r),
                'assign' => $canAssign,
                'complete' => $viewer->can('complete', $r),
                'cancel' => $viewer->can('cancel', $r),
            ],
            // Only dispatchers need the staff list (with schedule conflicts) for assigning.
            'staff' => $canAssign ? $this->workflow->staffWithConflicts($r) : [],
        ];
    }
}
