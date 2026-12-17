<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\Status;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * An allow-list. Staff see every Hot Seat. Anyone else sees one only while it is on stage (live or last
 * word) or closed on the Ember Wall, and only with the view permission and the kill switch off; its guest
 * of honor, host and panel (once asked) see their own at every step, so a tapped-out one still shows them that it ended.
 */
class ScopeSeatVisibility
{
    public function __construct(private readonly Rules $rules)
    {
    }

    /** @param Builder<Seat> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        if ($actor->hasPermission('ernestdefoe-hot-seat.moderate')) {
            return;
        }
        $public = $actor->hasPermission('ernestdefoe-hot-seat.view') && ! $this->rules->killed();

        $query->where(function (Builder $q) use ($actor, $public) {
            $q->whereRaw('1 = 0');
            if ($public) {
                $q->orWhereIn('hot_seat_events.status', Status::onStage())
                    ->orWhere(fn (Builder $w) => $w->where('hot_seat_events.status', Status::Closed->value)->where('hot_seat_events.on_wall', true));
            }
            if (! $actor->isGuest()) {
                $q->orWhere('hot_seat_events.guest_user_id', $actor->id)
                    ->orWhere('hot_seat_events.host_user_id', $actor->id)
                    ->orWhereExists(fn (QueryBuilder $p) => $p->selectRaw('1')->from('hot_seat_panelists')
                        ->whereColumn('hot_seat_panelists.event_id', 'hot_seat_events.id')
                        ->where('hot_seat_panelists.user_id', $actor->id)
                        ->whereIn('hot_seat_panelists.state', [Panelist::INVITED, Panelist::ACCEPTED, Panelist::REMOVED]));
            }
        });
    }
}
