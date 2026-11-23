<?php

namespace App\Support;

/** Choices shown on the personnel request form (web + app). Keys are stored; labels are shown. */
class PersonnelRequestOptions
{
    /** Old fixed keys: now built-in event categories (categories.code). Kept for labels of old data. */
    public const EVENT_TYPES = [
        'seminar' => 'Seminar',
        'meeting' => 'Meeting',
        'training' => 'Training / Workshop',
        'conference' => 'Conference / Forum',
        'ceremony' => 'Ceremony / Program',
        'other' => 'Other',
    ];

    public const ROLES = [
        'sound_system' => 'Sound system operator',
        'projector' => 'Projector / presentation',
        'livestream' => 'Livestream / video conference',
        'photo_video' => 'Photo / video documentation',
        'network' => 'Network / internet setup',
        'general_it' => 'General IT support',
    ];

    public const EQUIPMENT = [
        'projector' => 'Projector',
        'screen' => 'Projector screen',
        'laptop' => 'Laptop',
        'speakers' => 'Speakers',
        'microphone' => 'Microphone',
        'extension_cord' => 'Extension cord',
        'hdmi_cable' => 'HDMI cable',
        'printer' => 'Printer',
        'internet' => 'Internet / Wi-Fi',
        'camera' => 'Camera',
    ];

    public static function label(array $map, ?string $key): ?string
    {
        return $key === null ? null : ($map[$key] ?? $key);
    }

    /** @param  list<string>|null  $keys */
    public static function labels(array $map, ?array $keys): array
    {
        return array_values(array_map(fn ($k) => $map[$k] ?? $k, $keys ?? []));
    }

    /** As [{value, label}] for selects and checkbox lists. */
    public static function asOptions(array $map): array
    {
        return array_map(fn ($k, $v) => ['value' => $k, 'label' => $v], array_keys($map), $map);
    }

    /**
     * "Type of event" choices: Accomplishment categories with is_online = 2 (value = helpdesk category id).
     * Empty until an admin sets categories to "Personnel request" in Admin → Categories.
     */
    public static function eventTypes(): array
    {
        return \App\Models\Category::active()->forEvents()->get(['id', 'name'])
            ->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->values()->all();
    }

    /**
     * Category id for a submitted "Type of event": a category id, or an old key such as "seminar"
     * (sent by older app versions) mapped to its built-in category. Null when not a valid choice.
     */
    public static function eventCategoryId(?string $value): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $query = \App\Models\Category::active()->forEvents();

        return ctype_digit($value)
            ? $query->whereKey((int) $value)->value('id')
            : $query->where('code', $value)->value('id');
    }

    public static function all(): array
    {
        return [
            'event_types' => self::eventTypes(),
            'roles' => self::asOptions(self::ROLES),
            'equipment' => self::asOptions(self::EQUIPMENT),
        ];
    }
}
