<?php

namespace App\Services;

use App\Enums\PersonnelRequestStatus as S;
use App\Models\PersonnelRequest;
use App\Models\User;
use App\Notifications\PersonnelAssigned;
use App\Notifications\PersonnelRequestDecided;
use App\Notifications\PersonnelRequestSubmitted;
use App\Notifications\PersonnelRequestUpdated;
use App\Support\OfficeDirectory;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as Notify;

/**
 * Personnel request actions, shared by the web app and the mobile API.
 * Callers authorize with PersonnelRequestPolicy first.
 */
class PersonnelRequestWorkflow
{
    public function __construct(private OfficeDirectory $offices) {}

    /** @param  array<string, mixed>  $data  validated StorePersonnelRequest data */
    public function create(User $user, array $data, ?UploadedFile $memo = null): PersonnelRequest
    {
        $request = DB::transaction(function () use ($user, $data, $memo) {
            // "Type of event" is always saved as a category (an old key like "seminar" maps to its built-in category).
            $categoryId = \App\Support\PersonnelRequestOptions::eventCategoryId((string) ($data['event_type'] ?? ''));

            $request = PersonnelRequest::create([
                ...collect($data)->except('memo')->all(),
                'category_id' => $categoryId,
                'event_type' => null,
                'roles_needed' => array_values($data['roles_needed'] ?? []),
                'equipment' => array_values($data['equipment'] ?? []),
                'requester_id' => $user->id,
                'status' => S::Pending,
            ]);

            if ($memo) {
                $request->forceFill([
                    'memo_path' => $memo->store("personnel-requests/{$request->id}", 'local'),
                    'memo_original_name' => $memo->getClientOriginalName(),
                ])->save();
            }

            $request->logUpdate($user, 'created', null, null, S::Pending);

            return $request;
        });

        $this->send(User::dispatchers()->get(), new PersonnelRequestSubmitted($request, $this->offices->name($request->office_code)), $user);

        return $request;
    }

    public function approve(PersonnelRequest $request, User $by, ?string $note): void
    {
        $this->decide($request, $by, S::Approved, $note);
    }

    public function decline(PersonnelRequest $request, User $by, string $note): void
    {
        $this->decide($request, $by, S::Declined, $note);
    }

    private function decide(PersonnelRequest $request, User $by, S $to, ?string $note): void
    {
        DB::transaction(function () use ($request, $by, $to, $note) {
            $request->forceFill(['decision_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
            $request->changeStatus($to, $by, $note);
        });

        $this->send(collect([$request->requester]), new PersonnelRequestDecided($request, $by, $note), $by);
    }

    /**
     * Set the exact list of personnel. Newly added staff are notified.
     *
     * @param  list<int>  $userIds
     */
    public function assign(PersonnelRequest $request, User $by, array $userIds): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        $before = $request->personnel()->pluck('users.id')->all();
        $added = array_values(array_diff($userIds, $before));
        $removed = array_values(array_diff($before, $userIds));

        if (! $added && ! $removed) {
            return;
        }

        DB::transaction(function () use ($request, $by, $userIds, $added, $removed) {
            $request->personnel()->sync(collect($userIds)->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $by->id]])->all());

            $names = fn (array $ids) => User::whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');
            if ($added) {
                $request->logUpdate($by, 'assigned', 'assigned '.$names($added));
            }
            if ($removed) {
                $request->logUpdate($by, 'assigned', 'removed '.$names($removed));
            }

            $request->changeStatus($userIds ? S::Assigned : S::Approved, $by);
        });

        if ($added) {
            $this->send(User::whereIn('id', $added)->get(), new PersonnelAssigned($request, $by), $by);
            $this->send(
                collect([$request->requester]),
                new PersonnelAssigned($request, $by, true, $request->personnel()->orderBy('name')->pluck('name')->all()),
                $by,
            );
        }
    }

    public function complete(PersonnelRequest $request, User $by, ?string $note): void
    {
        $request->changeStatus(S::Completed, $by, $note);
        $this->send($this->otherSide($request, $by), new PersonnelRequestUpdated($request, $by, 'completed', $note), $by);

        // Record it in Accomplishment for each assigned person (never throws; retried if it fails).
        app(AccomplishmentPublisher::class)->publishRequest($request->fresh());
    }

    public function cancel(PersonnelRequest $request, User $by, ?string $note): void
    {
        $request->changeStatus(S::Cancelled, $by, $note);
        $this->send($this->otherSide($request, $by), new PersonnelRequestUpdated($request, $by, 'cancelled', $note), $by);
    }

    public function comment(PersonnelRequest $request, User $by, string $body): void
    {
        $request->logUpdate($by, 'comment', $body);
        $request->touch();
        $this->send($this->otherSide($request, $by), new PersonnelRequestUpdated($request, $by, 'comment', $body), $by);
    }

    /**
     * IT staff who can be assigned, with anything else they are booked for at the same time.
     * Conflicts are warnings only: the dispatcher may still assign them.
     */
    public function staffWithConflicts(PersonnelRequest $request): array
    {
        $assigned = $request->personnel()->pluck('users.id')->all();

        $busy = PersonnelRequest::query()
            ->whereKeyNot($request->id)
            ->whereIn('status', [S::Approved->value, S::Assigned->value])
            ->overlapping($request->starts_at, $request->ends_at)
            ->with('personnel:id')
            ->get(['id', 'request_no', 'title', 'starts_at', 'ends_at']);

        return User::staff()
            ->withCount(['assignedTickets as open_tickets_count' => fn ($q) => $q->open()])
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'phone'])
            ->map(function (User $u) use ($busy, $assigned) {
                $conflicts = $busy->filter(fn ($r) => $r->personnel->contains('id', $u->id))
                    ->map(fn ($r) => [
                        'request_no' => $r->request_no,
                        'title' => $r->title,
                        'starts_at' => $r->starts_at->toIso8601String(),
                        'ends_at' => $r->ends_at->toIso8601String(),
                    ])->values()->all();

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'role' => $u->role->label(),
                    'open_tickets' => $u->open_tickets_count,
                    'assigned' => in_array($u->id, $assigned, true),
                    'conflicts' => $conflicts,
                ];
            })->all();
    }

    /** Requester + assigned personnel; if nobody is assigned and the requester acted, the dispatchers. */
    private function otherSide(PersonnelRequest $request, User $actor): Collection
    {
        $request->loadMissing(['requester', 'personnel']);
        $recipients = collect([$request->requester])->merge($request->personnel);

        if ($request->personnel->isEmpty() && $actor->id === $request->requester_id) {
            $recipients = $recipients->merge(User::dispatchers()->get());
        }

        return $recipients;
    }

    /** Never notify the person who did the action. */
    private function send(Collection $users, Notification $notification, User $actor): void
    {
        $recipients = $users->filter()->unique('id')->reject(fn (User $u) => $u->id === $actor->id)->values();

        if ($recipients->isNotEmpty()) {
            Notify::send($recipients, $notification);
        }
    }
}
