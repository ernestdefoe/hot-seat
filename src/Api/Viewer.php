<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Access\Eligibility;
use ErnestDefoe\HotSeat\Access\Gate;
use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Remark;
use ErnestDefoe\HotSeat\RemarkWriter;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\Status;
use Flarum\User\User;

/**
 * What the actor can do on one Hot Seat's page, worked out by the same rules the writers enforce, so the
 * page only shows buttons that will work. Only on a single Hot Seat, never in a list.
 */
class Viewer
{
    public function __construct(private readonly Gate $gate, private readonly Eligibility $eligibility, private readonly RemarkWriter $writer)
    {
    }

    /** @return array<string, mixed> */
    public function of(User $actor, Seat $seat): array
    {
        // Read directly, not from the loaded relation: that one is the visibility-scoped include.
        $row = $actor->isGuest() ? null : Panelist::query()->where('event_id', $seat->id)->where('user_id', $actor->id)->first();
        $runs = $this->gate->runs($actor, $seat);

        return [
            'role' => $this->role($actor, $seat, $row),
            'panelState' => $row?->state,
            'runs' => $runs,
            'canTapOut' => $this->gate->canTapOut($actor, $seat),
            'canSet' => $row?->state === Panelist::ACCEPTED && $this->canSet($actor, $seat),
            'canHeckle' => $this->gate->open($seat, Status::Live) && $seat->heckles_enabled && $this->eligibility->refusal($actor, 'heckle') === null,
            'heckleWait' => ! $actor->isGuest() && $seat->status === Status::Live ? $this->writer->heckleWait($actor, $seat) : 0,
            'canLastWord' => $seat->isGuest($actor) && $this->gate->open($seat, Status::LastWord),
            'canReport' => $this->eligibility->refusal($actor, 'heckle') === null,
            'wallChoice' => $seat->isGuest($actor) || $runs ? $seat->wall_choice : null,
        ];
    }

    private function role(User $actor, Seat $seat, ?Panelist $row): ?string
    {
        return match (true) {
            $seat->isGuest($actor) => 'guest',
            $seat->isHost($actor) => 'host',
            $row !== null && $row->state !== Panelist::PENDING => 'panel',
            $this->gate->isStaff($actor) => 'staff',
            default => null,
        };
    }

    private function canSet(User $actor, Seat $seat): bool
    {
        return $this->gate->open($seat, Status::Live)
            && ! Remark::query()->where('event_id', $seat->id)->where('user_id', $actor->id)->where('kind', Remark::SET)
                ->whereIn('status', [Remark::HELD, Remark::VISIBLE, Remark::HIDDEN])->exists();
    }
}
