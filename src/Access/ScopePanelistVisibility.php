<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Seat;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who is on a panel. The public sees accepted panelists; the guest of honor, host and staff see everyone
 * asked (the guest of honor sees who would roast them before saying yes); a panelist sees their own row once
 * the invitation has gone out.
 */
class ScopePanelistVisibility
{
    /** @param Builder<Panelist> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        $query->whereIn('hot_seat_panelists.event_id', Seat::query()->whereVisibleTo($actor)->select('hot_seat_events.id'));
        if ($actor->hasPermission('ernestdefoe-hot-seat.moderate')) {
            return;
        }
        $query->where(function (Builder $q) use ($actor) {
            $q->where('hot_seat_panelists.state', Panelist::ACCEPTED);
            if ($actor->isGuest()) {
                return;
            }
            $q->orWhere(fn (Builder $own) => $own->where('hot_seat_panelists.user_id', $actor->id)->where('hot_seat_panelists.state', '!=', Panelist::PENDING))
                ->orWhereIn('hot_seat_panelists.event_id', Seat::query()->where('host_user_id', $actor->id)->select('id'))
                ->orWhereIn('hot_seat_panelists.event_id', Seat::query()->where('guest_user_id', $actor->id)->select('id'));
        });
    }
}
