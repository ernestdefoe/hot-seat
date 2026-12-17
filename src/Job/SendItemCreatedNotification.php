<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Job;

use ErnestDefoe\HotSeat\Item;
use ErnestDefoe\HotSeat\Notification\ItemCreatedBlueprint;
use Flarum\Group\Group;
use Flarum\Notification\NotificationSyncer;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/** Tells the administrators, except the author, about a new item: one query for all of them. */
class SendItemCreatedNotification extends AbstractJob
{
    public function __construct(private readonly int $itemId)
    {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications): void
    {
        $item = Item::query()->with('user')->find($this->itemId);
        if ($item === null || $item->user === null) {
            return;
        }

        $admins = User::query()
            ->whereHas('groups', fn (Builder $groups) => $groups->where('groups.id', Group::ADMINISTRATOR_ID))
            ->where('users.id', '!=', $item->user_id)
            ->get()
            ->all();

        if ($admins !== []) {
            $notifications->sync(new ItemCreatedBlueprint($item, $item->user), $admins);
        }
    }
}
