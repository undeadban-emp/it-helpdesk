<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only audit trail (who did what, when, from where).
 * Always stored in the helpdesk database, even for records that live elsewhere (e.g. Accomplishment).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** Readable names for record types in the audit page. */
    public const TYPES = [
        AccomplishmentCategory::class => 'Ticket category',
        AccomplishmentRecord::class => 'Accomplishment',
        User::class => 'User account',
    ];

    protected $fillable = ['user_id', 'action', 'auditable_type', 'auditable_id', 'label', 'old_values', 'new_values', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Rows are never changed or removed once written.
        static::updating(fn () => throw new LogicException('Audit log rows cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log rows cannot be deleted.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Write one audit row for the current user/request. */
    public static function record(string $action, ?Model $model = null, ?array $old = null, ?array $new = null, ?string $label = null): self
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return static::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'auditable_type' => $model ? $model::class : null,
            'auditable_id' => $model?->getKey() !== null ? (string) $model->getKey() : null,
            'label' => $label !== null ? mb_substr($label, 0, 200) : null,
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }
}
