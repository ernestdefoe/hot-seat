<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use ErnestDefoe\HotSeat\Remark;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\Status;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * An allow-list on top of the Hot Seat's own visibility. Staff see everything. Everyone else sees visible
 * remarks, except in a tapped-out Hot Seat, where only the guest of honor still does. Authors see their own
 * at any status; the host sees held, hidden and sent-back ones to act on; the guest of honor sees the ones
 * they hid, to undo it.
 */
class ScopeRemarkVisibility
{
    /** @param Builder<Remark> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        $query->whereIn('hot_seat_remarks.event_id', Seat::query()->whereVisibleTo($actor)->select('hot_seat_events.id'));
        if ($actor->hasPermission('ernestdefoe-hot-seat.moderate')) {
            return;
        }

        $query->where(function (Builder $q) use ($actor) {
            $q->where(fn (Builder $v) => $v->where('hot_seat_remarks.status', Remark::VISIBLE)
                ->whereIn('hot_seat_remarks.event_id', Seat::query()->where('status', '!=', Status::TappedOut->value)->select('id')));
            if ($actor->isGuest()) {
                return;
            }
            $q->orWhere('hot_seat_remarks.user_id', $actor->id)
                ->orWhere(fn (Builder $g) => $g->where(fn (Builder $own) => $own->where('hot_seat_remarks.status', Remark::VISIBLE)
                    ->orWhere(fn (Builder $hid) => $hid->where('hot_seat_remarks.status', Remark::HIDDEN)->where('hot_seat_remarks.hidden_reason', 'guest')))
                    ->whereIn('hot_seat_remarks.event_id', Seat::query()->where('guest_user_id', $actor->id)->select('id')))
                ->orWhere(fn (Builder $h) => $h->whereIn('hot_seat_remarks.status', [Remark::HELD, Remark::HIDDEN, Remark::REJECTED])
                    ->whereIn('hot_seat_remarks.event_id', Seat::query()->where('host_user_id', $actor->id)
                        ->where('status', '!=', Status::TappedOut->value)->select('id')));
        });
    }
}
