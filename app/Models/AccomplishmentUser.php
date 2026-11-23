<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * IT staff account in the Accomplishment system (ITU-SERVER, Accomplishment.dbo.users).
 * Read-only, and only safe columns are ever selected (never password or email).
 * Helpdesk users link to one via users.accomplishment_user_id.
 *
 * @property int $id
 * @property string $firstname
 * @property string $middlename
 * @property string $lastname
 * @property string $username
 * @property string $position
 */
class AccomplishmentUser extends Model
{
    public const COLUMNS = ['id', 'firstname', 'middlename', 'lastname', 'username', 'position'];

    protected $connection = 'accomplishment';

    protected $table = 'users';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['id' => 'integer'];
    }

    protected static function booted(): void
    {
        $block = fn () => throw new LogicException('Accomplishment users are read-only.');

        static::creating($block);
        static::updating($block);
        static::deleting($block);
    }

    public function scopeSafe(Builder $query): Builder
    {
        return $query->select(self::COLUMNS);
    }

    /** "Juan D. Cruz" */
    public function fullName(): string
    {
        $middle = trim((string) $this->middlename);

        return trim(implode(' ', array_filter([
            trim((string) $this->firstname),
            $middle !== '' ? mb_strtoupper(mb_substr($middle, 0, 1)).'.' : null,
            trim((string) $this->lastname),
        ])));
    }

    /** @return list<array{value: int, label: string, username: string}> for dropdowns */
    public static function options(): array
    {
        return static::query()->safe()->orderBy('lastname')->orderBy('firstname')->get()
            ->map(fn (self $u) => [
                'value' => $u->id,
                'label' => $u->fullName().(trim((string) $u->position) !== '' ? ' — '.trim($u->position) : ''),
                'username' => (string) $u->username,
            ])->all();
    }
}
