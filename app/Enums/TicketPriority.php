<?php

namespace App\Enums;

enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Target resolution time used to compute the ticket's due date. */
    public function slaHours(): int
    {
        return match ($this) {
            self::Low => 72,
            self::Normal => 24,
            self::High => 4,
            self::Critical => 1,
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $p) => [
            'value' => $p->value,
            'label' => $p->label(),
            'hint' => $p->slaHours() < 24 ? "within {$p->slaHours()} hr" : 'within '.($p->slaHours() / 24).' day(s)',
        ], self::cases());
    }
}
