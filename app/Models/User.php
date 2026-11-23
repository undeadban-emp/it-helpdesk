<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use Auditable, HasApiTokens, HasFactory, Notifiable;

    /**
     * Role is deliberately NOT fillable — only admins change it, explicitly.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'office_code',
        'phone',
        'employee_id',
        'accomplishment_user_id',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** Defaults for new models (mirrors the DB defaults). */
    protected $attributes = [
        'role' => 'requester',
        'max_active_tickets' => 3,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'max_active_tickets' => 'integer',
        ];
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class, 'technician_id');
    }

    /** Tickets assigned to this person that still need work. */
    public function activeTicketCount(): int
    {
        return $this->assignedTickets()->open()->count();
    }

    /** Readable name in the audit log. */
    public function auditLabel(): string
    {
        return "{$this->name} (@{$this->username})";
    }

    public function isStaff(): bool
    {
        return $this->role->isStaff();
    }

    /** Only technicians take tickets (accept from the pool or get assigned). Admins and dispatchers only assign. */
    public function isTechnician(): bool
    {
        return $this->role === Role::Technician;
    }

    public function scopeTechnicians(Builder $query): Builder
    {
        return $query->where('role', Role::Technician->value);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Admins and dispatchers can manage the whole queue. */
    public function canDispatch(): bool
    {
        return in_array($this->role, [Role::Admin, Role::Dispatcher], true);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'office_code', 'OfficeCode');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_tech_id');
    }

    /** Events (personnel requests) this IT staff member is assigned to. */
    public function personnelAssignments(): BelongsToMany
    {
        return $this->belongsToMany(PersonnelRequest::class, 'personnel_request_assignments')->withTimestamps();
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'technician_skills');
    }

    public function scopeStaff(Builder $query): Builder
    {
        return $query->where('role', '!=', Role::Requester->value);
    }

    public function scopeDispatchers(Builder $query): Builder
    {
        return $query->whereIn('role', [Role::Admin->value, Role::Dispatcher->value]);
    }
}
