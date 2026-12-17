<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\Status;
use Flarum\User\User;

/** Who may do what in one Hot Seat. */
class Gate
{
    public function __construct(private readonly Rules $rules)
    {
    }

    public function isStaff(User $actor): bool
    {
        return $actor->hasPermission('ernestdefoe-hot-seat.moderate');
    }

    /** Host or staff: approve sets, pause, remove panelists, tap out for the guest of honor. */
    public function runs(User $actor, Seat $seat): bool
    {
        return $this->isStaff($actor) || ($seat->isHost($actor) && $actor->hasPermission('ernestdefoe-hot-seat.host'));
    }

    /** May end it now: the guest of honor always, while it isn't over; host and staff too. */
    public function canTapOut(User $actor, Seat $seat): bool
    {
        return ! $seat->status->over() && ($seat->isGuest($actor) || $this->runs($actor, $seat));
    }

    /** Posting is open: live (or last word), not paused, and the forum's kill switch is off. */
    public function open(Seat $seat, Status $phase): bool
    {
        return $seat->status === $phase && ! $seat->isPaused() && ! $this->rules->killed();
    }

    public function acceptedPanelist(User $actor, Seat $seat): bool
    {
        return $seat->panelistFor($actor)?->state === Panelist::ACCEPTED;
    }
}
