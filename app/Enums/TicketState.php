<?php

namespace App\Enums;

enum TicketState: string
{
    case New = 'new';
    case Open = 'open';
    case Paused = 'paused';
    case Closed = 'closed';
    case Deleted = 'deleted';

    /**
     * Closed tickets may be reopened; deleted tickets are final.
     */
    public function canTransitionTo(self $target): bool
    {
        if ($this === $target) {
            return true;
        }

        return match ($this) {
            self::Deleted => false,
            self::Closed => in_array($target, [self::Open, self::Deleted], true),
            default => true,
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::New, self::Open, self::Paused], true);
    }
}
