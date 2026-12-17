<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Console;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Access\Rules;
use ErnestDefoe\HotSeat\Clock;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\Status;
use Flarum\Console\AbstractCommand;
use Illuminate\Database\Eloquent\Builder;
use Psr\Log\LoggerInterface;

/**
 * `php flarum hot-seat:tick`, every minute from Flarum's scheduler: opens, moves to the last word, closes
 * and expires Hot Seats on time. Opening a Hot Seat's page does the same for that one when the scheduler
 * isn't running.
 */
class TickCommand extends AbstractCommand
{
    public function __construct(private readonly Clock $clock, private readonly LoggerInterface $logger)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('hot-seat:tick')->setDescription('Moves every Hot Seat that is due to its next step.');
    }

    protected function fire(): int
    {
        $now = Carbon::now();
        $due = Seat::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->whereIn('status', [Status::Invited->value, Status::Panel->value])->where(fn (Builder $t) => $t
                ->where('starts_at', '<=', $now)->orWhere('created_at', '<=', $now->copy()->subDays(Rules::INVITE_DAYS))))
            ->orWhere(fn (Builder $w) => $w->where('status', Status::Live->value)->where('live_ends_at', '<=', $now))
            ->orWhere(fn (Builder $w) => $w->where('status', Status::LastWord->value)->where('last_word_ends_at', '<=', $now))
            ->orWhere(fn (Builder $w) => $w->where('status', Status::Closed->value)->where('wall_choice', 'ask')->whereNull('wall_asked_at')
                ->where('ended_at', '<=', $now->copy()->subDays(Rules::WALL_ASK_DAYS))))
            ->orderBy('id')->lazyById(100);

        foreach ($due as $seat) {
            // One that fails is logged and skipped: the others still move on time.
            try {
                $this->clock->advance($seat);
            } catch (\Throwable $e) {
                $this->logger->error("hot-seat:tick could not move Hot Seat {$seat->id}: {$e->getMessage()}", ['exception' => $e]);
            }
        }

        return 0;
    }
}
