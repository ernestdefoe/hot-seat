<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Search;

use ErnestDefoe\HotSeat\Remark;
use Flarum\Search\Database\AbstractSearcher;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** A Hot Seat's remarks the actor may see, with whether they burned or reported each (one subquery each). */
class RemarkSearcher extends AbstractSearcher
{
    /** @return Builder<Remark> */
    public function getQuery(User $actor): Builder
    {
        return Remark::query()->whereVisibleTo($actor)->select('hot_seat_remarks.*')->withViewer($actor);
    }
}
