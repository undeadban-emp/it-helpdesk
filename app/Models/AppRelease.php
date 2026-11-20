<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An uploaded build of the Android app. "Latest" = highest version_code. */
class AppRelease extends Model
{
    protected $fillable = [
        'version_name', 'version_code', 'path', 'original_name', 'size',
        'sha256', 'release_notes', 'is_mandatory', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'version_code' => 'integer',
            'size' => 'integer',
            'is_mandatory' => 'boolean',
            'uploaded_by' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('version_code');
    }

    public static function latestRelease(): ?self
    {
        return static::query()->newestFirst()->first();
    }

    public function downloadName(): string
    {
        return "app-v{$this->version_name}-{$this->version_code}.apk";
    }
}
