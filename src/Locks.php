<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;

/**
 * Short locks around check-then-insert (one set per panelist, the heckle cool-down, the caps on starting),
 * so two requests at once can't both pass. Taken with get(), never block(): a second request is told to try
 * again instead of holding a PHP worker. Each expires on its own after 10 seconds if a save fails.
 * One instance per request (HotSeatServiceProvider), released by the same writer that took it.
 */
class Locks
{
    /** @var array<string, Lock> */
    private array $held = [];

    public function __construct(private readonly Repository $cache, private readonly Refuse $refuse)
    {
    }

    public function hold(string $name): void
    {
        $store = $this->cache->getStore();
        if (! $store instanceof LockProvider || isset($this->held[$name])) {
            return;
        }
        $lock = $store->lock('ernestdefoe-hot-seat.lock.'.$name, 10);
        if ($lock->get() !== true) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.busy');
        }
        $this->held[$name] = $lock;
    }

    public function release(string $name): void
    {
        $this->held[$name]?->release();
        unset($this->held[$name]);
    }
}
