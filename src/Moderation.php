<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Access\Eligibility;
use ErnestDefoe\HotSeat\Access\Gate;
use ErnestDefoe\HotSeat\Access\Rules;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Acting on one remark: approve or send back a held one (host or staff), hide (the guest of honor, host or
 * staff), restore, report, and Burn. Counters move with one UPDATE each, never below zero.
 */
class Moderation
{
    public function __construct(
        private readonly Gate $gate,
        private readonly Rules $rules,
        private readonly Eligibility $eligibility,
        private readonly Notifier $notifier,
        private readonly Refuse $refuse,
    ) {
    }

    public function review(User $actor, Remark $remark, bool $approve): Remark
    {
        $seat = $remark->seat;
        if (! $this->gate->runs($actor, $seat) || $remark->status !== Remark::HELD || $seat->status->over()) {
            throw new PermissionDeniedException();
        }
        // Conditional on HELD: two moderators at once, or an edit in between, can't both win.
        $changed = Remark::query()->whereKey($remark->id)->where('status', Remark::HELD)
            ->update(['status' => $approve ? Remark::VISIBLE : Remark::REJECTED, 'approved_at' => $approve ? Carbon::now() : null]);
        if ($changed !== 1) {
            throw new PermissionDeniedException();
        }
        $remark->status = $approve ? Remark::VISIBLE : Remark::REJECTED;
        LogEntry::write($seat, $actor, $approve ? 'approved' : 'sent_back', $remark);
        if ($remark->user_id !== null) {
            $this->notifier->send($seat, $approve ? 'approved' : 'sent_back', [$remark->user_id], $actor, $remark);
        }

        return $remark;
    }

    /** The guest of honor hides anything in their own Hot Seat without a word to the author; staff review it. */
    public function hide(User $actor, Remark $remark): Remark
    {
        $seat = $remark->seat;
        $byGuest = $seat->isGuest($actor);
        if ($remark->status !== Remark::VISIBLE || (! $byGuest && ! $this->gate->runs($actor, $seat))) {
            throw new PermissionDeniedException();
        }
        $remark->status = Remark::HIDDEN;
        $remark->hidden_reason = $byGuest ? 'guest' : 'staff';
        $remark->save();
        LogEntry::write($seat, $actor, 'hidden', $remark);

        return $remark;
    }

    public function restore(User $actor, Remark $remark): Remark
    {
        $seat = $remark->seat;
        $ownHide = $seat->isGuest($actor) && $remark->hidden_reason === 'guest';
        if ($remark->status !== Remark::HIDDEN || (! $ownHide && ! $this->gate->runs($actor, $seat))) {
            throw new PermissionDeniedException();
        }
        $remark->status = Remark::VISIBLE;
        $remark->hidden_reason = null;
        $remark->save();
        LogEntry::write($seat, $actor, 'restored', $remark);

        return $remark;
    }

    /** "Crosses a line": enough reports from members who pass the trust bar hide it until staff look. */
    public function report(User $actor, Remark $remark): Remark
    {
        if ($remark->status !== Remark::VISIBLE || $remark->user_id === $actor->id || $this->eligibility->refusal($actor, 'heckle') !== null) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.cannot_report');
        }
        if (! $this->once(Report::query(), $remark->id, $actor->id)) {
            return $remark;
        }
        Remark::query()->whereKey($remark->id)->increment('report_count');
        $remark->refresh();
        if ($remark->report_count >= $this->rules->int('report_threshold')) {
            Remark::query()->whereKey($remark->id)->where('status', Remark::VISIBLE)->update(['status' => Remark::HIDDEN, 'hidden_reason' => 'reports']);
            $remark->refresh();
            LogEntry::write($remark->seat, null, 'auto_hidden', $remark);
        }

        return $remark;
    }

    /** Burn or un-burn: while on stage only, never your own. Heat freezes when the Hot Seat closes. */
    public function burn(User $actor, Remark $remark, bool $on): Remark
    {
        $seat = $remark->seat;
        // Same trust bar as heckles: new or recently suspended accounts can't move heat or the awards.
        if ($actor->isGuest() || $remark->user_id === $actor->id || $remark->status !== Remark::VISIBLE
            || ! in_array($seat->status, [Status::Live, Status::LastWord], true) || $this->eligibility->refusal($actor, 'heckle') !== null) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.cannot_burn');
        }
        $changed = $on
            ? $this->once(Burn::query(), $remark->id, $actor->id)
            : Burn::query()->where('remark_id', $remark->id)->where('user_id', $actor->id)->delete() > 0;
        if ($changed) {
            $this->bump($remark, $on ? 1 : -1);
        }
        $remark->refresh();

        return $remark;
    }

    private function bump(Remark $remark, int $by): void
    {
        if ($by > 0) {
            Remark::query()->whereKey($remark->id)->increment('burn_count');
            Seat::query()->whereKey($remark->event_id)->increment('heat');

            return;
        }
        // Only above zero: never below.
        Remark::query()->whereKey($remark->id)->where('burn_count', '>', 0)->decrement('burn_count');
        Seat::query()->whereKey($remark->event_id)->where('heat', '>', 0)->decrement('heat');
    }

    /**
     * @template T of Burn|Report
     *
     * @param Builder<T> $query
     */
    private function once(Builder $query, int $remarkId, int $userId): bool
    {
        // The primary key on (remark, member) turns a second time into a no-op on every database.
        return $query->insertOrIgnore(['remark_id' => $remarkId, 'user_id' => $userId, 'created_at' => Carbon::now()]) > 0;
    }
}
