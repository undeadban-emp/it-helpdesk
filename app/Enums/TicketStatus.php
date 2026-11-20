<?php

namespace App\Enums;

/**
 * Ticket workflow (kept deliberately simple for the offices):
 *
 *   Submitted ──accept/assign──▶ Acknowledged ──resolve──▶ Resolved (final)
 *                                   │   ▲
 *                     put on hold   ▼   │  "Item arrived" (office) / resume (IT)
 *                                 On Hold
 *
 * Acknowledged means a technician has taken the ticket and is coming.
 * Cancelled is only for withdrawing a ticket while it is still Submitted.
 */
enum TicketStatus: string
{
    case Submitted = 'submitted';
    case Acknowledged = 'acknowledged';
    case OnHold = 'on_hold';
    case Resolved = 'resolved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Acknowledged => 'Acknowledged',
            self::OnHold => 'On Hold',
            self::Resolved => 'Resolved',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Still needs work (counts toward queues and SLA). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Submitted, self::Acknowledged, self::OnHold], true);
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return array_values(array_map(
            fn (self $s) => $s->value,
            array_filter(self::cases(), fn (self $s) => $s->isOpen()),
        ));
    }

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
