<?php

namespace App\Models;

use App\Enums\PersonnelRequestStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An office's request for IT personnel to assist at an event. */
class PersonnelRequest extends Model
{
    protected $fillable = [
        'requester_id', 'office_code', 'title', 'event_type', 'category_id', 'venue', 'starts_at', 'ends_at',
        'personnel_count', 'roles_needed', 'equipment', 'equipment_other', 'purpose',
        'contact_name', 'contact_phone', 'memo_path', 'memo_original_name', 'status',
    ];

    protected function casts(): array
    {
        return [
            'requester_id' => 'integer',
            'decided_by' => 'integer',
            'category_id' => 'integer',
            'personnel_count' => 'integer',
            'roles_needed' => 'array',
            'equipment' => 'array',
            'status' => PersonnelRequestStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'decided_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // PR-2026-00001, based on the identity value. Update only this column
        // (a full save would also write the identity id, which SQL Server rejects).
        static::created(function (PersonnelRequest $request) {
            $no = sprintf('PR-%s-%05d', $request->created_at->format('Y'), $request->id);
            static::query()->whereKey($request->getKey())->update(['request_no' => $no]);
            $request->setAttribute('request_no', $no)->syncOriginalAttribute('request_no');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'request_no';
    }

    // ---- Relationships ---------------------------------------------------------

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** IT staff assigned to this event. */
    /** Event type (Accomplishment category, is_online = 2). Old requests use event_type keys instead. */
    public function category(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** "Seminar" — the category name, or the old fixed label. */
    public function eventTypeLabel(): string
    {
        return $this->category?->name
            ?? \App\Support\PersonnelRequestOptions::label(\App\Support\PersonnelRequestOptions::EVENT_TYPES, $this->event_type)
            ?? '—';
    }

    public function personnel(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'personnel_request_assignments')
            ->withPivot('assigned_by', 'accomplishment_id', 'accomplishment_error')
            ->withTimestamps();
    }

    public function updates(): HasMany
    {
        return $this->hasMany(PersonnelRequestUpdate::class)->orderBy('created_at')->orderBy('id');
    }

    // ---- Scopes ------------------------------------------------------------------

    /** Office staff see their own requests; IT staff see everything. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isStaff() ? $query : $query->where('requester_id', $user->id);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', PersonnelRequestStatus::activeValues());
    }

    /** Events whose time range overlaps [$start, $end). */
    public function scopeOverlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    /**
     * List tabs shared by the web page and the app:
     *  active   — still happening (pending/approved/assigned)
     *  pending  — waiting for approval (dispatchers)
     *  assigned — events I am assigned to (IT staff)
     *  upcoming — approved/assigned events that haven't ended
     *  past     — finished, declined, cancelled or already over
     *  all      — everything
     */
    public function scopeInTab(Builder $query, string $tab, User $user): Builder
    {
        $query->visibleTo($user);
        $finished = [PersonnelRequestStatus::Completed->value, PersonnelRequestStatus::Declined->value, PersonnelRequestStatus::Cancelled->value];

        return match ($tab) {
            'pending' => $query->where('status', PersonnelRequestStatus::Pending->value)->orderBy('starts_at'),
            'assigned' => $query->active()->whereHas('personnel', fn ($q) => $q->whereKey($user->id))
                ->where('ends_at', '>=', now()->subDay())->orderBy('starts_at'),
            'upcoming' => $query->whereIn('status', [PersonnelRequestStatus::Approved->value, PersonnelRequestStatus::Assigned->value])
                ->where('ends_at', '>=', now())->orderBy('starts_at'),
            'past' => $query->where(fn ($w) => $w->whereIn('status', $finished)->orWhere('ends_at', '<', now()))
                ->orderByDesc('starts_at'),
            'all' => $query->latest('id'),
            default => $query->active()->orderBy('starts_at'),
        };
    }

    /** First tab to show for this user. */
    public static function defaultTab(User $user): string
    {
        return match (true) {
            $user->canDispatch() => 'pending',
            $user->isStaff() => 'assigned',
            default => 'active',
        };
    }

    /** @return list<string> */
    public static function tabsFor(User $user): array
    {
        return match (true) {
            $user->canDispatch() => ['pending', 'upcoming', 'assigned', 'past', 'all'],
            $user->isStaff() => ['assigned', 'upcoming', 'past', 'all'],
            default => ['active', 'past', 'all'],
        };
    }

    // ---- Helpers -------------------------------------------------------------------

    public function isAssignedTo(User $user): bool
    {
        return $this->personnel()->whereKey($user->id)->exists();
    }

    public function hasEnded(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    public function hasStarted(): bool
    {
        return $this->starts_at !== null && $this->starts_at->isPast();
    }

    public function logUpdate(?User $user, string $type, ?string $body = null, ?PersonnelRequestStatus $from = null, ?PersonnelRequestStatus $to = null): PersonnelRequestUpdate
    {
        return $this->updates()->create([
            'user_id' => $user?->id,
            'type' => $type,
            'body' => $body,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'created_at' => now(),
        ]);
    }

    public function changeStatus(PersonnelRequestStatus $to, ?User $by, ?string $note = null): void
    {
        $from = $this->status;
        if ($from === $to) {
            return;
        }

        $this->status = $to;
        if ($to === PersonnelRequestStatus::Completed) {
            $this->completed_at = now();
        }
        $this->save();

        $this->logUpdate($by, 'status', $note, $from, $to);
    }
}
