<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

/**
 * Where a Hot Seat is. Invited waits for the guest of honor; Panel waits for the start time with the guest's
 * yes; Live takes sets and heckles; LastWord is the guest's alone; the rest are over.
 */
enum Status: string
{
    case Invited = 'invited';
    case Declined = 'declined';
    case Expired = 'expired';
    case Panel = 'panel';
    case Live = 'live';
    case LastWord = 'last_word';
    case Closed = 'closed';
    case TappedOut = 'tapped_out';
    case Cancelled = 'cancelled';

    /** @return list<string> the guest of honor said yes and it has not ended */
    public static function running(): array
    {
        return [self::Panel->value, self::Live->value, self::LastWord->value];
    }

    /** @return list<string> asked or running: what cool-downs and caps count */
    public static function active(): array
    {
        return [self::Invited->value, ...self::running()];
    }

    /** Over for good: nothing can be posted, accepted or changed except the Ember Wall choice. */
    public function over(): bool
    {
        return in_array($this, [self::Declined, self::Expired, self::Closed, self::TappedOut, self::Cancelled], true);
    }

    /** @return list<string> statuses the public sees (Closed only while on the Ember Wall). */
    public static function onStage(): array
    {
        return [self::Live->value, self::LastWord->value];
    }
}
