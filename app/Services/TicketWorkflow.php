<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketCommented;
use App\Notifications\TicketReleased;
use App\Notifications\TicketStatusChanged;
use App\Support\TicketNotifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Ticket actions shared by the web app (Inertia) and the mobile API.
 * Authorization is done by the callers (TicketPolicy); this class only performs the change
 * and sends the notifications.
 */
class TicketWorkflow
{
    public function __construct(private TicketNotifier $notifier, private AccomplishmentPublisher $accomplishments) {}

    /**
     * @param  array<string, mixed>  $data  validated StoreTicketRequest data
     * @param  UploadedFile[]  $files
     */
    public function create(User $user, array $data, array $files = []): Ticket
    {
        $priority = TicketPriority::from($data['priority']);

        $ticket = DB::transaction(function () use ($user, $data, $files, $priority) {
            $ticket = Ticket::create([
                ...collect($data)->except('attachments')->all(),
                'requester_id' => $user->id,
                'status' => TicketStatus::Submitted,
                'due_at' => now()->addHours($priority->slaHours()),
            ]);

            foreach ($files as $file) {
                $ticket->attachments()->create([
                    'user_id' => $user->id,
                    'path' => $file->store("tickets/{$ticket->id}", 'local'),
                    'original_name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ]);
            }

            $ticket->logUpdate($user, 'created', null, null, TicketStatus::Submitted);

            return $ticket;
        });

        $ticket->load(['category', 'requester']);
        $this->notifier->newTicket($ticket, $user);

        return $ticket;
    }

    /**
     * Backjob: the repair failed again after the ticket was closed. Files a NEW ticket
     * linked to the original (which stays closed, so its history and times stay accurate).
     * It goes to the open pool like any new ticket.
     *
     * @param  UploadedFile[]  $files
     */
    public function backjob(Ticket $original, User $user, string $reason, array $files = []): Ticket
    {
        $backjob = DB::transaction(function () use ($original, $user, $reason, $files) {
            $backjob = Ticket::create([
                'backjob_of_id' => $original->id,
                'requester_id' => $user->id === $original->requester_id ? $user->id : $original->requester_id,
                'office_code' => $original->office_code,
                'category_id' => $original->category_id,
                'subject' => mb_strimwidth('Backjob: '.$original->subject, 0, 150, '…'),
                'description' => $reason,
                'asset_tag' => $original->asset_tag,
                'contact_phone' => $original->contact_phone,
                'priority' => $original->priority,
                'status' => TicketStatus::Submitted,
                'due_at' => now()->addHours($original->priority->slaHours()),
            ]);

            foreach ($files as $file) {
                $backjob->attachments()->create([
                    'user_id' => $user->id,
                    'path' => $file->store("tickets/{$backjob->id}", 'local'),
                    'original_name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ]);
            }

            $backjob->logUpdate($user, 'created', "Backjob of {$original->ticket_no}", null, TicketStatus::Submitted);
            $original->logUpdate($user, 'backjob', "Requested a backjob: {$backjob->ticket_no}. {$reason}");
            $original->touch();

            return $backjob;
        });

        $backjob->load(['category', 'requester', 'backjobOf.technician']);
        $this->notifier->backjob($backjob, $user);

        return $backjob;
    }

    public function comment(Ticket $ticket, User $user, string $body): void
    {
        $ticket->logUpdate($user, 'comment', $body);
        $ticket->touch();
        $this->notifier->otherSide($ticket, $user, new TicketCommented($ticket, $user, $body));
    }

    /** Status change (On Hold, resume, cancel). Whoever didn't make the change is notified. */
    public function transition(Ticket $ticket, User $user, TicketStatus $to, ?string $note): void
    {
        $ticket->changeStatus($to, $user, $note);
        $this->notifier->otherSide($ticket, $user, new TicketStatusChanged($ticket, $user, $note));
    }

    /** Resolved is final. The technician records what the problem was and how it was fixed. */
    public function resolve(Ticket $ticket, User $user, string $findings, string $solution): void
    {
        DB::transaction(function () use ($ticket, $user, $findings, $solution) {
            $ticket->forceFill(['findings' => $findings, 'solution' => $solution]);
            $ticket->changeStatus(TicketStatus::Resolved, $user, "Issue found: {$findings}\nSolution: {$solution}");
        });

        // Record it in the Accomplishment system for the technician (never throws; retried if it fails).
        $this->accomplishments->publish($ticket->fresh());

        $this->notifier->otherSide($ticket, $user, new TicketStatusChanged($ticket, $user, "Solution: {$solution}"));
    }

    /**
     * Apply a validated UpdateTicketStatusRequest.
     *
     * @param  array{status: string, note?: ?string, findings?: ?string, solution?: ?string}  $data
     * @return string message for the user
     */
    public function applyStatus(Ticket $ticket, User $user, array $data): string
    {
        return match (TicketStatus::from($data['status'])) {
            TicketStatus::Resolved => tap('Ticket resolved.', fn () => $this->resolve($ticket, $user, $data['findings'], $data['solution'])),
            TicketStatus::OnHold => tap('Ticket put on hold. The office will be notified.', fn () => $this->transition($ticket, $user, TicketStatus::OnHold, $data['note'])),
            default => tap('Work resumed.', fn () => $this->transition($ticket, $user, TicketStatus::Acknowledged, $data['note'] ?? 'Work resumed.')),
        };
    }

    /** On Hold → Acknowledged when the office reports the needed item (part) has arrived. */
    public function itemArrived(Ticket $ticket, User $user, ?string $note): void
    {
        $text = 'The item has arrived.'.($note ? " {$note}" : '');
        $ticket->changeStatus(TicketStatus::Acknowledged, $user, $text);
        $this->notifier->otherSide($ticket, $user, new TicketStatusChanged($ticket, $user, $text));
    }

    /**
     * Technician takes a ticket from the open pool.
     *
     * @return string|null an error message, or null on success
     */
    public function accept(Ticket $ticket, User $user): ?string
    {
        if (! $ticket->isInPool()) {
            return 'Another technician already took this ticket.';
        }

        $limit = $user->max_active_tickets;
        if ($user->activeTicketCount() >= $limit) {
            return "You already have {$limit} active tickets. Finish or release one first.";
        }

        $from = $ticket->status;

        // Atomic claim: only succeeds if nobody else claimed it in the meantime.
        $claimed = DB::transaction(function () use ($ticket, $user, $from) {
            $rows = Ticket::whereKey($ticket->getKey())
                ->inPool()
                ->update([
                    'assigned_tech_id' => $user->id,
                    'status' => TicketStatus::Acknowledged->value,
                    'assignment_source' => 'self',
                    'accepted_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($rows === 0) {
                return false;
            }

            $ticket->refresh()->logUpdate($user, 'assigned', 'accepted this ticket', $from, TicketStatus::Acknowledged);

            return true;
        });

        if (! $claimed) {
            return 'Another technician already took this ticket.';
        }

        if ($ticket->requester_id !== $user->id) {
            $ticket->requester->notify(new TicketStatusChanged($ticket, $user, "{$user->name} accepted your ticket and is coming."));
        }

        return null;
    }

    /** Give the ticket back to the open pool (Submitted, unassigned). */
    public function release(Ticket $ticket, User $user, string $reason): void
    {
        DB::transaction(function () use ($ticket, $user, $reason) {
            $from = $ticket->status;
            $ticket->forceFill([
                'assigned_tech_id' => null,
                'assignment_source' => null,
                'accepted_at' => null,
                'status' => TicketStatus::Submitted,
            ])->save();
            $ticket->logUpdate($user, 'released', $reason, $from, TicketStatus::Submitted);
        });

        $this->notifier->dispatchers(new TicketReleased($ticket, $user, $reason), $user);
    }
}
