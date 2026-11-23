<?php

namespace App\Services;

use App\Enums\PersonnelRequestStatus;
use App\Enums\TicketStatus;
use App\Models\AccomplishmentRecord;
use App\Models\PersonnelRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Support\OfficeDirectory;
use App\Support\PersonnelRequestOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records work in Accomplishment.dbo.accomplishments (ITU-SERVER) for the linked Accomplishment
 * account (users.accomplishment_user_id): resolved tickets (the technician) and completed personnel
 * requests (one row per assigned IT staff member).
 *
 * - Called after a ticket is resolved, and by `helpdesk:push-accomplishments` (retries).
 * - Idempotent: a ticket is recorded at most once (tickets.accomplishment_id, plus a check on
 *   control_no + user_id in Accomplishment).
 * - Never throws: resolving a ticket must work even when ITU-SERVER is down. Problems are
 *   stored in tickets.accomplishment_error and retried later.
 */
class AccomplishmentPublisher
{
    public const NOT_LINKED = 'Technician is not linked to an Accomplishment account.';

    public function __construct(private OfficeDirectory $offices) {}

    /** @return int|null the Accomplishment record id, or null when skipped/failed */
    public function publish(Ticket $ticket): ?int
    {
        if (! $this->eligible($ticket)) {
            return null;
        }

        $ticket->loadMissing(['technician', 'requester', 'category']);
        $accountId = $ticket->technician?->accomplishment_user_id;
        if (! $accountId) {
            $this->fail($ticket, self::NOT_LINKED);

            return null;
        }

        try {
            $existing = AccomplishmentRecord::query()
                ->where('control_no', $ticket->ticket_no)
                ->where('user_id', $accountId)
                ->value('id');

            $id = $existing ?? AccomplishmentRecord::create($this->row($ticket, (int) $accountId))->id;

            $ticket->forceFill(['accomplishment_id' => (int) $id, 'accomplishment_error' => null])->saveQuietly();

            return (int) $id;
        } catch (Throwable $e) {
            Log::warning("Could not record {$ticket->ticket_no} in Accomplishment: ".$e->getMessage());
            $this->fail($ticket, 'Could not reach the Accomplishment database. It will be retried automatically.');

            return null;
        }
    }

    /**
     * Completed personnel request → one accomplishment row per assigned IT staff member
     * (each with their linked Accomplishment account). Errors are stored on the assignment.
     *
     * @return int rows recorded now (including reused existing rows)
     */
    public function publishRequest(PersonnelRequest $request): int
    {
        if (! config('helpdesk.accomplishment.enabled')
            || $request->status !== PersonnelRequestStatus::Completed
            || $request->completed_at === null
            || $request->completed_at->lt($this->since())) {
            return 0;
        }

        $request->loadMissing(['personnel', 'requester', 'decider', 'category']);
        $recorded = 0;

        foreach ($request->personnel as $person) {
            if ($person->pivot->accomplishment_id) {
                continue;
            }
            $accountId = $person->accomplishment_user_id;
            if (! $accountId) {
                $this->failAssignment($request, $person, self::NOT_LINKED);

                continue;
            }

            try {
                $id = AccomplishmentRecord::query()->where('control_no', $request->request_no)->where('user_id', $accountId)->value('id')
                    ?? AccomplishmentRecord::create($this->requestRow($request, (int) $accountId))->id;
                $request->personnel()->updateExistingPivot($person->id, ['accomplishment_id' => (int) $id, 'accomplishment_error' => null]);
                $recorded++;
            } catch (Throwable $e) {
                Log::warning("Could not record {$request->request_no} for {$person->username} in Accomplishment: ".$e->getMessage());
                $this->failAssignment($request, $person, 'Could not reach the Accomplishment database. It will be retried automatically.');
            }
        }

        return $recorded;
    }

    private function requestRow(PersonnelRequest $r, int $accountId): array
    {
        $roles = PersonnelRequestOptions::labels(PersonnelRequestOptions::ROLES, $r->roles_needed);

        return [
            'user_id' => $accountId,
            'control_no' => $r->request_no,
            'office' => $this->officeName($r->office_code),
            'request_date' => $r->created_at,
            'date_acted' => $r->decided_at ?? $r->starts_at,
            'date_completed' => $r->completed_at,
            'problem' => Str::limit($r->eventTypeLabel().': '.$r->title, 255, ''),
            'solution' => Str::limit('Provided IT assistance at '.$r->venue.($roles ? ' ('.implode(', ', $roles).')' : ''), 255, ''),
            'requested_by' => Str::limit((string) ($r->requester?->name ?? ''), 255, ''),
            'approved_by' => Str::limit((string) ($r->decider?->name ?? ''), 255, ''),
            'category' => $r->category?->accomplishment_id ?? (int) config('helpdesk.accomplishment.fallback_category'),
        ];
    }

    private function failAssignment(PersonnelRequest $request, User $person, string $message): void
    {
        if ($person->pivot->accomplishment_error !== $message) {
            $request->personnel()->updateExistingPivot($person->id, ['accomplishment_error' => $message]);
        }
    }

    /** Office short name (e.g. "COA"), falling back to the full name or the code. */
    private function officeName(?string $code): string
    {
        $office = collect($this->offices->all())->firstWhere('code', trim((string) $code));

        return Str::limit(trim((string) ($office['short'] ?? '')) ?: ($office['name'] ?? (string) $code), 255, '');
    }

    /** Resolved, not yet recorded, resolved on/after go-live, feature on. */
    public function eligible(Ticket $ticket): bool
    {
        return config('helpdesk.accomplishment.enabled')
            && $ticket->status === TicketStatus::Resolved
            && $ticket->accomplishment_id === null
            && $ticket->resolved_at !== null
            && $ticket->resolved_at->gte($this->since());
    }

    public function since(): Carbon
    {
        return Carbon::parse((string) config('helpdesk.accomplishment.since'))->startOfDay();
    }

    /** Field mapping (see CLAUDE.md "Accomplishment"). problem/solution are nvarchar(255). */
    private function row(Ticket $t, int $accountId): array
    {
        return [
            'user_id' => $accountId,
            'control_no' => $t->ticket_no,
            'office' => $this->officeName($t->office_code),
            'request_date' => $t->created_at,
            'date_acted' => $t->accepted_at ?? $t->created_at,
            'date_completed' => $t->resolved_at,
            'problem' => Str::limit(trim((string) $t->findings) ?: (string) $t->subject, 255, ''),
            'solution' => Str::limit(trim((string) $t->solution) ?: '—', 255, ''),
            'requested_by' => Str::limit((string) ($t->requester?->name ?? ''), 255, ''),
            'approved_by' => '',
            'category' => $t->category?->accomplishment_id ?? (int) config('helpdesk.accomplishment.fallback_category'),
        ];
    }

    private function fail(Ticket $ticket, string $message): void
    {
        if ($ticket->accomplishment_error !== $message) {
            $ticket->forceFill(['accomplishment_error' => $message])->saveQuietly();
        }
    }
}
