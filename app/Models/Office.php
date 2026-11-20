<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Office record from the existing DTRPayroll database (dbo.Office).
 * Read-only: offices are maintained in the payroll system, not here.
 *
 * @property string $OfficeCode
 * @property string $Description
 * @property string|null $OfficeShort
 */
class Office extends Model
{
    protected $connection = 'dtr_payroll';

    protected $table = 'Office';

    protected $primaryKey = 'OfficeCode';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $appends = ['code', 'name', 'short'];

    protected $visible = ['code', 'name', 'short'];

    protected static function booted(): void
    {
        $block = fn () => throw new LogicException('DTRPayroll offices are read-only.');

        static::creating($block);
        static::updating($block);
        static::deleting($block);
    }

    public function getCodeAttribute(): string
    {
        return trim($this->OfficeCode);
    }

    public function getNameAttribute(): string
    {
        return trim($this->Description);
    }

    public function getShortAttribute(): ?string
    {
        return $this->OfficeShort ? trim($this->OfficeShort) : null;
    }

    /** Only the columns the helpdesk needs, sorted by name. */
    public function scopeForSelect(Builder $query): Builder
    {
        return $query->select(['OfficeCode', 'Description', 'OfficeShort'])->orderBy('Description');
    }
}
