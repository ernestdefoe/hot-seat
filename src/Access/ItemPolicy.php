<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use ErnestDefoe\HotSeat\Item;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

/**
 * An item is its owner's: they may delete it. Anyone else falls through to the forum's own rules,
 * so administrators still can.
 */
class ItemPolicy extends AbstractPolicy
{
    public function delete(User $actor, Item $item): ?string
    {
        return ! $actor->isGuest() && $item->user_id === $actor->id ? $this->allow() : null;
    }
}
