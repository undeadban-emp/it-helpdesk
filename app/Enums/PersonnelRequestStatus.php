<?php

namespace App\Enums;

enum PersonnelRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Assigned = 'assigned';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending approval',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
            self::Assigned => 'Personnel assigned',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Still going to happen (counts for schedules and conflicts). */
    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Approved, self::Assigned], true);
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return [self::Pending->value, self::Approved->value, self::Assigned->value];
    }

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
