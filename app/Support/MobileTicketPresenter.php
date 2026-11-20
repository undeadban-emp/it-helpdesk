<?php

namespace App\Support;

use App\Http\Controllers\TicketController;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketUpdate;
use App\Models\User;

/** Shapes tickets and users as JSON for the Android app (/api/mobile). */
class MobileTicketPresenter
{
    public function __construct(private OfficeDirectory $offices) {}

    public function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => ['value' => $user->role->value, 'label' => $user->role->label()],
            // The app picks its home screen from these flags.
            'is_staff' => $user->isStaff(),
            'can_dispatch' => $user->canDispatch(),
            'is_admin' => $user->isAdmin(),
            'office_code' => $user->office_code,
            'office' => $this->offices->name($user->office_code),
            'max_active_tickets' => $user->max_active_tickets,
        ];
    }

    public function listItem(Ticket $t): array
    {
        return [
            'id' => $t->id,
            'ticket_no' => $t->ticket_no,
            'subject' => $t->subject,
            'office_code' => $t->office_code,
            'office' => $this->offices->name($t->office_code) ?? $t->office_code,
            'category' => $t->category?->name,
            'priority' => ['value' => $t->priority->value, 'label' => $t->priority->label()],
            'status' => ['value' => $t->status->value, 'label' => $t->status->label()],
            'requester' => $t->requester?->name,
            'technician' => $t->technician?->name,
            'is_overdue' => $t->isOverdue(),
            'is_backjob' => $t->isBackjob(),
            'due_at' => $t->due_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'updated_at' => $t->updated_at?->toIso8601String(),
        ];
    }

    public function detail(Ticket $ticket, User $viewer): array
    {
        $ticket->load(['category:id,name', 'requester:id,name,username,email,phone', 'technician:id,name,phone',
            'updates.user:id,name,role', 'attachments']);

        return [
            ...$this->listItem($ticket),
            'description' => $ticket->description,
            'asset_tag' => $ticket->asset_tag,
            'contact_phone' => $ticket->contact_phone,
            'requester' => $ticket->requester->only(['id', 'name', 'username', 'email', 'phone']),
            'technician' => $ticket->technician?->only(['id', 'name', 'phone']),
            'resolved_at' => $ticket->resolved_at?->toIso8601String(),
            'findings' => $ticket->findings,
            'solution' => $ticket->solution,
            ...TicketController::backjobInfo($ticket),
            'attachments' => $ticket->attachments->map(fn (TicketAttachment $a) => [
                'id' => $a->id,
                'name' => $a->original_name,
                'is_image' => $a->isImage(),
                'url' => route('api.mobile.tickets.attachment', [$ticket, $a]),
            ])->values(),
            'timeline' => $ticket->updates->map(fn (TicketUpdate $u) => [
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
                'comment' => $viewer->can('comment', $ticket),
                'update_status' => $viewer->can('updateStatus', $ticket),
                'cancel' => $viewer->can('cancel', $ticket),
                'accept' => $viewer->can('accept', $ticket),
                'release' => $viewer->can('release', $ticket),
                'item_arrived' => $viewer->can('itemArrived', $ticket),
                'backjob' => $viewer->can('backjob', $ticket),
            ],
        ];
    }
}
