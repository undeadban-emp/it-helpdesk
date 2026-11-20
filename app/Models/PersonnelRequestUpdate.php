<?php

namespace App\Models;

use App\Enums\PersonnelRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonnelRequestUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'type', 'body', 'from_status', 'to_status', 'created_at'];

    protected function casts(): array
    {
        return [
            'personnel_request_id' => 'integer',
            'user_id' => 'integer',
            'from_status' => PersonnelRequestStatus::class,
            'to_status' => PersonnelRequestStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PersonnelRequest::class, 'personnel_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
