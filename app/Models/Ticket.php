<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'requester_id', 'office_code', 'category_id', 'subject', 'description',
        'asset_tag', 'contact_phone', 'priority', 'status', 'due_at', 'backjob_of_id',
        'findings', 'solution',
    ];

    protected function casts(): array
    {
        return [
            // Explicit integer casts: some drivers (SQL Server) return IDs as strings.
            'requester_id' => 'integer',
            'backjob_of_id' => 'integer',
            'assigned_tech_id' => 'integer',
            'category_id' => 'integer',
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'due_at' => 'datetime',
            'accepted_at' => 'datetime',
            'accomplishment_id' => 'integer',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // IT-2026-00001 — based on the identity value, so it is always unique.
        // Update only this column: a full save here would also try to write the
        // identity `id`, which SQL Server rejects.
        static::created(function (Ticket $ticket) {
            $ticketNo = sprintf('IT-%s-%05d', $ticket->created_at->format('Y'), $ticket->id);
            static::query()->whereKey($ticket->getKey())->update(['ticket_no' => $ticketNo]);
            $ticket->setAttribute('ticket_no', $ticketNo)->syncOriginalAttribute('ticket_no');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ticket_no';
    }

    // ---- Relationships -------------------------------------------------

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_tech_id');
    }

    /** Office name comes from DTRPayroll (separate query, separate connection). */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'office_code', 'OfficeCode');
    }

    /** The closed ticket this backjob re-opens the work for. */
    public function backjobOf(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'backjob_of_id');
    }

    /** Backjobs filed against this ticket. */
    public function backjobs(): HasMany
    {
        return $this->hasMany(Ticket::class, 'backjob_of_id');
    }

    public function isBackjob(): bool
    {
        return $this->backjob_of_id !== null;
    }

    /** Last moment a backjob can be requested, or null if the ticket isn't resolved. */
    public function backjobDeadline(): ?\Carbon\CarbonInterface
    {
        return $this->status === TicketStatus::Resolved
            ? $this->resolved_at?->copy()->addDays(config('helpdesk.backjob_days'))
            : null;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(TicketUpdate::class)->orderBy('created_at')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    /** Old GPS trip history (trip tracking is no longer used; kept for records). */
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    /** Waiting in the open pool for a technician to accept. */
    public function scopeInPool(Builder $query): Builder
    {
        return $query->whereNull('assigned_tech_id')->where('status', TicketStatus::Submitted->value);
    }

    public function isInPool(): bool
    {
        return $this->assigned_tech_id === null && $this->status === TicketStatus::Submitted;
    }

    // ---- Scopes --------------------------------------------------------

    /** Requesters only see their own tickets; IT staff see everything. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isStaff() ? $query : $query->where('requester_id', $user->id);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', TicketStatus::openValues());
    }

    // ---- Domain actions (each one writes to the timeline) ---------------

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_at !== null && $this->due_at->isPast();
    }

    public function logUpdate(?User $user, string $type, ?string $body = null, ?TicketStatus $from = null, ?TicketStatus $to = null): TicketUpdate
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

    public function changeStatus(TicketStatus $to, ?User $by, ?string $note = null): void
    {
        $from = $this->status;
        if ($from === $to) {
            return;
        }

        $this->status = $to;
        if ($to === TicketStatus::Resolved) {
            $this->resolved_at = now();
        }
        if ($to->isOpen()) {
            $this->resolved_at = null;
        }
        $this->save();

        $this->logUpdate($by, 'status', $note, $from, $to);
    }
}
