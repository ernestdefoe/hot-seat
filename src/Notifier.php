<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use ErnestDefoe\HotSeat\Access\Rules;
use ErnestDefoe\HotSeat\Job\SendNotice;
use Flarum\Group\Group;
use Flarum\Group\Permission;
use Flarum\User\User;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Eloquent\Builder;

/** Puts notices on the queue. The guest of honor gets few on purpose: invited, live, closed, wall ask. */
class Notifier
{
    public function __construct(private readonly Queue $queue)
    {
    }

    /** @param list<int> $userIds */
    public function send(Seat $seat, string $what, array $userIds, ?User $from = null, ?Remark $remark = null): void
    {
        if ($userIds !== []) {
            $this->queue->push(new SendNotice($seat->id, $what, array_values(array_unique($userIds)), $from?->id, $remark?->id));
        }
    }

    /** @return list<int> host and accepted panelists (not the guest of honor) */
    public function crew(Seat $seat): array
    {
        $ids = Ids::list(Panelist::query()->where('event_id', $seat->id)->where('state', Panelist::ACCEPTED)->pluck('user_id'));
        if ($seat->host_user_id !== null) {
            $ids[] = $seat->host_user_id;
        }

        return $ids;
    }

    /** @return list<int> the staff to tell about a set waiting when there is no host left: administrators too */
    public function staff(): array
    {
        $groups = [Group::ADMINISTRATOR_ID, ...Ids::list(Permission::query()->where('permission', 'ernestdefoe-hot-seat.moderate')->pluck('group_id'))];

        return Ids::list(User::query()->whereHas('groups', fn (Builder $g) => $g->whereIn('groups.id', $groups))
            ->orderBy('users.id')->limit(Rules::STAFF_NOTICE_MAX)->pluck('users.id'));
    }
}
