<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Access\Rules;

/**
 * Moves one Hot Seat to its next step when its time comes. Every move is a conditional UPDATE on the old
 * status, so two runs at once (the scheduler and a page view) can never both make it.
 */
class Clock
{
    public function __construct(private readonly Notifier $notifier, private readonly Awards $awards)
    {
    }

    public function due(Seat $seat): bool
    {
        $now = Carbon::now();

        return match ($seat->status) {
            Status::Invited => $now->gte($seat->starts_at) || $now->gte($seat->created_at->copy()->addDays(Rules::INVITE_DAYS)),
            Status::Panel => $now->gte($seat->starts_at),
            Status::Live => $now->gte($seat->live_ends_at),
            Status::LastWord => $now->gte($seat->last_word_ends_at),
            Status::Closed => $seat->wall_choice === 'ask' && $seat->wall_asked_at === null && $seat->ended_at !== null
                && $now->gte($seat->ended_at->copy()->addDays(Rules::WALL_ASK_DAYS)),
            default => false,
        };
    }

    /** Catches up every step that is due (a Hot Seat nobody looked at for days goes all the way). */
    public function advance(Seat $seat): void
    {
        for ($step = 0; $step < 5 && $this->due($seat); $step++) {
            $this->step($seat);
        }
    }

    private function step(Seat $seat): void
    {
        match ($seat->status) {
            Status::Invited => $this->move($seat, Status::Expired, ['ended_at' => Carbon::now()], 'expired', [$seat->host_user_id]),
            Status::Panel => $this->start($seat),
            Status::Live => $this->move($seat, Status::LastWord, [], null, []),
            Status::LastWord => $this->close($seat),
            Status::Closed => $this->askWall($seat),
            default => null,
        };
    }

    /** Opens with at least two accepted panelists; otherwise it is called off. Unanswered invites lapse. */
    private function start(Seat $seat): void
    {
        $accepted = Panelist::query()->where('event_id', $seat->id)->where('state', Panelist::ACCEPTED)->count();
        if ($accepted < Rules::PANEL_MIN) {
            $this->move($seat, Status::Cancelled, ['ended_at' => Carbon::now()], 'cancelled', [$seat->guest_user_id, ...$this->notifier->crew($seat)]);

            return;
        }
        Panelist::query()->where('event_id', $seat->id)->where('state', Panelist::INVITED)->update(['state' => Panelist::DECLINED]);
        $this->move($seat, Status::Live, [], 'live', [$seat->guest_user_id, ...$this->notifier->crew($seat)]);
    }

    private function close(Seat $seat): void
    {
        // The move and the awards together: if awards fail, the move is undone and the next tick tries again.
        $moved = Seat::query()->getConnection()->transaction(function () use ($seat): bool {
            $moved = $this->move($seat, Status::Closed, [
                'ended_at' => Carbon::now(),
                'paused_at' => null,
                'on_wall' => $seat->wall_choice === 'yes',
            ], null, []);
            if ($moved) {
                $this->awards->give($seat);
            }

            return $moved;
        });
        if ($moved) {
            $this->notifier->send($seat, 'closed', [$seat->guest_user_id, ...$this->notifier->crew($seat)]);
        }
    }

    private function askWall(Seat $seat): void
    {
        $asked = Seat::query()->whereKey($seat->id)->whereNull('wall_asked_at')->update(['wall_asked_at' => Carbon::now()]);
        $seat->reread();
        if ($asked === 1) {
            $this->notifier->send($seat, 'wall_ask', [$seat->guest_user_id]);
        }
    }

    /**
     * @param array<string, mixed> $extra
     * @param list<int|null> $tell
     */
    private function move(Seat $seat, Status $to, array $extra, ?string $notice, array $tell): bool
    {
        $moved = Seat::query()->whereKey($seat->id)->where('status', $seat->status->value)->update(['status' => $to->value, ...$extra]) === 1;
        $seat->reread();
        if ($moved) {
            LogEntry::write($seat, null, $to->value);
            if ($notice !== null) {
                $this->notifier->send($seat, $notice, array_values(array_filter($tell, fn (?int $id): bool => $id !== null)));
            }
        }

        return $moved;
    }
}
