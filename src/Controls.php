<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Access\Gate;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;

/** Tap out, pause, remove a panelist, and the Ember Wall choice. Each is logged. */
class Controls
{
    public function __construct(private readonly Gate $gate, private readonly Notifier $notifier, private readonly Refuse $refuse)
    {
    }

    /**
     * Ends it at once for everyone. No reason is asked, nothing counts against the guest of honor, no awards
     * go out, and the crew hears only "This Hot Seat has ended.".
     */
    public function tapOut(User $actor, Seat $seat): Seat
    {
        if (! $this->gate->canTapOut($actor, $seat)) {
            throw new PermissionDeniedException();
        }
        $crew = $this->notifier->crew($seat);
        // Conditional on the status it was read with: never undoes a close the scheduler just made.
        if (! $seat->transition(Status::TappedOut, ['ended_at' => Carbon::now(), 'ended_by_user_id' => $actor->id, 'paused_at' => null, 'on_wall' => false])) {
            throw new PermissionDeniedException();
        }
        LogEntry::write($seat, $actor, 'tapped_out');
        $this->notifier->send($seat, 'ended', $seat->isGuest($actor) ? $crew : [...$crew, $seat->guest_user_id]);

        return $seat;
    }

    public function pause(User $actor, Seat $seat, bool $paused): Seat
    {
        if (! $this->gate->runs($actor, $seat) || ! in_array($seat->status, [Status::Live, Status::LastWord], true)) {
            throw new PermissionDeniedException();
        }
        if ($paused !== $seat->isPaused()) {
            $seat->paused_at = $paused ? Carbon::now() : null;
            $seat->save();
            LogEntry::write($seat, $actor, $paused ? 'paused' : 'resumed');
        }

        return $seat;
    }

    public function heckles(User $actor, Seat $seat, bool $on): Seat
    {
        if (! $this->gate->runs($actor, $seat) || $seat->status->over()) {
            throw new PermissionDeniedException();
        }
        if ($on !== $seat->heckles_enabled) {
            $seat->heckles_enabled = $on;
            $seat->save();
            LogEntry::write($seat, $actor, $on ? 'heckles_on' : 'heckles_off');
        }

        return $seat;
    }

    /** Takes a panelist off; a set they still have waiting is sent back. */
    public function removePanelist(User $actor, Seat $seat, mixed $userId): Seat
    {
        if (! $this->gate->runs($actor, $seat) || $seat->status->over()) {
            throw new PermissionDeniedException();
        }
        $row = is_numeric($userId) ? $seat->panelists->first(fn (Panelist $p): bool => $p->user_id === (int) $userId) : null;
        if ($row === null || in_array($row->state, [Panelist::REMOVED, Panelist::DECLINED], true)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.not_on_panel');
        }
        $row->state = Panelist::REMOVED;
        $row->save();
        Remark::query()->where('event_id', $seat->id)->where('user_id', $row->user_id)->where('status', Remark::HELD)->update(['status' => Remark::REJECTED]);
        LogEntry::write($seat, $actor, 'removed');

        return $seat;
    }

    /**
     * The guest of honor's Ember Wall choice: yes puts a closed Hot Seat on the wall, no (or staff) retires
     * it, any time later.
     */
    public function wall(User $actor, Seat $seat, mixed $choice): Seat
    {
        $staff = $this->gate->isStaff($actor);
        if (! in_array($choice, ['yes', 'ask', 'no'], true) || (! $seat->isGuest($actor) && ! ($staff && $choice === 'no'))) {
            throw new PermissionDeniedException();
        }
        if ($seat->status === Status::TappedOut || in_array($seat->status, [Status::Declined, Status::Expired, Status::Cancelled], true)) {
            throw new PermissionDeniedException();
        }
        $seat->wall_choice = $choice;
        $seat->on_wall = $choice === 'yes' && $seat->status === Status::Closed;
        $seat->save();
        LogEntry::write($seat, $actor, $seat->on_wall ? 'on_wall' : 'off_wall');

        return $seat;
    }
}
