<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Search;

use ErnestDefoe\HotSeat\Seat;
use Flarum\Search\Database\AbstractSearcher;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** The Grill and the Ember Wall: Hot Seats the actor may see. */
class SeatSearcher extends AbstractSearcher
{
    /** @return Builder<Seat> */
    public function getQuery(User $actor): Builder
    {
        return Seat::query()->whereVisibleTo($actor)->select('hot_seat_events.*');
    }
}
