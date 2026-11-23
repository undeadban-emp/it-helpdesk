<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Category in the Accomplishment database on ITU-SERVER (dbo.categories). is_online decides where the
 * helpdesk uses it: 1 = New Ticket, 2 = personnel request "Type of event", 0/NULL = not shown.
 * Shared with the Accomplishment system: admins add and edit them in Admin → Categories
 * (every change is audited); CategorySync copies the shown ones into the helpdesk.
 * Never deleted: accomplishments use these categories. Set is_online to 0 to hide one.
 *
 * @property int $id
 * @property string $description
 * @property string $remarks
 * @property int|null $is_online
 */
class AccomplishmentCategory extends Model
{
    use Auditable;

    /** is_online values: where the category is used in the helpdesk. */
    public const SHOW_NONE = 0;

    public const SHOW_TICKET = 1; // New Ticket "What kind of problem?"

    public const SHOW_EVENT = 2; // Personnel request "Type of event"

    /** Values used in Accomplishment's `remarks` column. */
    public const REMARKS = ['Discharged', 'Resolved'];

    protected $connection = 'accomplishment';

    protected $table = 'categories';

    protected $fillable = ['description', 'remarks', 'is_online'];

    protected function casts(): array
    {
        return ['id' => 'integer', 'is_online' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Accomplishment categories are never deleted; turn is_online off instead.'));
    }

    /** Used somewhere in the helpdesk (tickets or events). */
    public function scopeShown(Builder $query): Builder
    {
        return $query->whereIn('is_online', [self::SHOW_TICKET, self::SHOW_EVENT]);
    }

    /** 0 = not shown, 1 = New Ticket, 2 = personnel request. NULL counts as 0. */
    public function showIn(): int
    {
        $v = (int) $this->is_online;

        return in_array($v, [self::SHOW_TICKET, self::SHOW_EVENT], true) ? $v : self::SHOW_NONE;
    }

    public function auditLabel(): string
    {
        return (string) $this->description;
    }
}
