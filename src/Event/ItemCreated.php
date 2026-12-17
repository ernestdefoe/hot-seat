<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Event;

use ErnestDefoe\HotSeat\Item;
use Flarum\User\User;

/** An item was just created. Other extensions can listen for it too. */
class ItemCreated
{
    public function __construct(public readonly Item $item, public readonly User $actor)
    {
    }
}
