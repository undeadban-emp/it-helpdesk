<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Work record in the Accomplishment system (ITU-SERVER, Accomplishment.dbo.accomplishments).
 * The helpdesk adds one when a ticket is resolved (App\Services\AccomplishmentPublisher).
 * Never updated or deleted by the helpdesk. Every insert is audited.
 *
 * @property int $id
 * @property int $user_id
 * @property string $control_no
 */
class AccomplishmentRecord extends Model
{
    use Auditable;

    protected $connection = 'accomplishment';

    protected $table = 'accomplishments';

    protected $fillable = [
        'user_id', 'control_no', 'office', 'request_date', 'date_acted', 'date_completed',
        'problem', 'solution', 'requested_by', 'approved_by', 'category',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'user_id' => 'integer',
            'category' => 'integer',
            'request_date' => 'datetime',
            'date_acted' => 'datetime',
            'date_completed' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The helpdesk never changes Accomplishment records.'));
        static::deleting(fn () => throw new LogicException('The helpdesk never deletes Accomplishment records.'));
    }

    public function auditLabel(): string
    {
        return (string) $this->control_no;
    }
}
