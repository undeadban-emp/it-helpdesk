<?php

namespace App\Enums;

enum Role: string
{
    case Requester = 'requester';
    case Technician = 'technician';
    case Dispatcher = 'dispatcher';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Requester => 'Requester',
            self::Technician => 'IT Technician',
            self::Dispatcher => 'Dispatcher',
            self::Admin => 'Administrator',
        };
    }

    /** IT personnel who work on tickets. */
    public function isStaff(): bool
    {
        return $this !== self::Requester;
    }

    public static function options(): array
    {
        return array_map(fn (self $r) => ['value' => $r->value, 'label' => $r->label()], self::cases());
    }
}
