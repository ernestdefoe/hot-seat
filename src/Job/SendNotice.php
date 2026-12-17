<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Job;

use ErnestDefoe\HotSeat\Notification\InviteBlueprint;
use ErnestDefoe\HotSeat\Notification\UpdateBlueprint;
use ErnestDefoe\HotSeat\Seat;
use Flarum\Notification\NotificationSyncer;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;

/** Sends one notice to a list of members, off the request: two queries, however many recipients. */
class SendNotice extends AbstractJob
{
    /** @param list<int> $userIds */
    public function __construct(
        private readonly int $seatId,
        private readonly string $what,
        private readonly array $userIds,
        private readonly ?int $fromId = null,
        private readonly ?int $remarkId = null,
    ) {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications): void
    {
        $seat = Seat::query()->with('guest')->find($this->seatId);
        $ids = array_values(array_unique(array_filter($this->userIds, fn (int $id): bool => $id !== $this->fromId)));
        if ($seat === null || $ids === []) {
            return;
        }
        $users = User::query()->whereIn('id', [...$ids, ...($this->fromId !== null ? [$this->fromId] : [])])->get()->keyBy('id');
        $from = $this->fromId !== null ? $users->get($this->fromId) : null;
        $recipients = array_values(array_filter(array_map(fn (int $id) => $users->get($id), $ids)));

        $blueprint = in_array($this->what, ['seat', 'panel'], true)
            ? new InviteBlueprint($seat, $from, $this->what)
            : new UpdateBlueprint($seat, $from, $this->what, $this->remarkId);

        if ($recipients !== []) {
            $notifications->sync($blueprint, $recipients);
        }
    }
}
