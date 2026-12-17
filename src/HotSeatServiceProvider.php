<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Flarum\Foundation\AbstractServiceProvider;

/** Locks is shared within a request, so the writer that takes a lock in one hook releases it in the next. */
class HotSeatServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Locks::class);
    }
}
