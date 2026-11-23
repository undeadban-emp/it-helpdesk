<?php

namespace App\Models;

use App\Enums\TicketPriority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Helpdesk category. kind = 'ticket' (New Ticket "What kind of problem?") or 'event'
 * (personnel request "Type of event"). Linked ones are copied from Accomplishment by CategorySync
 * (is_online 1 → ticket, 2 → event).
 */
class Category extends Model
{
    use HasFactory;

    public const KIND_TICKET = 'ticket';

    public const KIND_EVENT = 'event';

    protected $fillable = ['name', 'description', 'default_priority', 'is_active', 'kind', 'code'];

    protected $attributes = ['kind' => self::KIND_TICKET];

    protected function casts(): array
    {
        return [
            'default_priority' => TicketPriority::class,
            'is_active' => 'boolean',
            'accomplishment_id' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('name');
    }

    public function scopeForTickets(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_TICKET);
    }

    public function scopeForEvents(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_EVENT);
    }

    public function personnelRequests(): HasMany
    {
        return $this->hasMany(PersonnelRequest::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'technician_skills');
    }
}
