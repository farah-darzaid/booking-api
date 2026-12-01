<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    /** Statuses that occupy the calendar. */
    public static function active(): array
    {
        return [self::Pending, self::Confirmed];
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Pending => in_array($to, [self::Confirmed, self::Cancelled], true),
            self::Confirmed => in_array($to, [self::Completed, self::Cancelled], true),
            default => false,
        };
    }
}
