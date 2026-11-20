<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One technician journey to an office for a ticket ("Start Trip" → "Arrived"). */
class Trip extends Model
{
    protected $fillable = ['ticket_id', 'technician_id', 'started_at', 'arrived_at', 'arrival_method', 'ended_at'];

    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'technician_id' => 'integer',
            'started_at' => 'datetime',
            'arrived_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function pings(): HasMany
    {
        return $this->hasMany(LocationPing::class);
    }

    /** Started and not yet arrived/ended. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('arrived_at')->whereNull('ended_at');
    }
}
