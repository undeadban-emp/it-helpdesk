<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

/**
 * Writes an audit_logs row whenever the model is created, updated, deleted or restored.
 *
 * A model can set:
 *   protected array $auditExclude = ['password', ...];  // never stored
 *   public function auditLabel(): string { ... }          // readable name in the audit page
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($m) => AuditLog::record('created', $m, null, $m->auditValues($m->getAttributes()), $m->auditLabelValue()));

        static::updated(function ($m) {
            $changes = $m->auditValues($m->getChanges());
            unset($changes['updated_at']);
            if (! $changes) {
                return;
            }
            $old = array_intersect_key($m->auditValues($m->getOriginal()), $changes);
            AuditLog::record('updated', $m, $old, $changes, $m->auditLabelValue());
        });

        static::deleted(fn ($m) => AuditLog::record('deleted', $m, $m->auditValues($m->getOriginal()), null, $m->auditLabelValue()));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($m) => AuditLog::record('restored', $m, null, null, $m->auditLabelValue()));
        }
    }

    /** Drop excluded/secret fields and timestamps. */
    protected function auditValues(array $values): array
    {
        $exclude = array_merge(['password', 'remember_token', 'created_at', 'updated_at'], property_exists($this, 'auditExclude') ? $this->auditExclude : []);

        return array_diff_key($values, array_flip($exclude));
    }

    protected function auditLabelValue(): ?string
    {
        return method_exists($this, 'auditLabel') ? $this->auditLabel() : null;
    }
}
