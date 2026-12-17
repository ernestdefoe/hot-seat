<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Job;

use ErnestDefoe\HotSeat\Clock;
use ErnestDefoe\HotSeat\Seat;
use Flarum\Queue\AbstractJob;

/** Moves one Hot Seat that is overdue, queued when its page is opened and the scheduler is behind. */
class CatchUp extends AbstractJob
{
    public function __construct(private readonly int $seatId)
    {
        parent::__construct();
    }

    public function handle(Clock $clock): void
    {
        $seat = Seat::query()->find($this->seatId);
        if ($seat !== null) {
            $clock->advance($seat);
        }
    }
}
