<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\Status;
use Illuminate\Database\Eloquent\Builder;

/**
 * The waiting periods. Each is one indexed query, read straight from the Hot Seats themselves: nothing to
 * keep in step.
 */
class Cooldowns
{
    public function __construct(private readonly Rules $rules)
    {
    }

    /** Asked, running, or closed too recently to be asked again. Tapping out never counts against anyone. */
    public function guestBusy(int $userId): bool
    {
        $since = Carbon::now()->subDays($this->rules->int('guest_cooldown_days'));

        return Seat::query()->where('guest_user_id', $userId)->where(fn (Builder $q) => $q
            ->whereIn('status', [Status::Invited->value, Status::Panel->value, Status::Live->value, Status::LastWord->value])
            ->orWhere(fn (Builder $c) => $c->where('status', Status::Closed->value)->where('ended_at', '>', $since)))
            ->exists();
    }

    /** "Not this time" from this member keeps this host from asking again for a while. */
    public function hostTurnedDown(int $hostId, int $guestId): bool
    {
        return Seat::query()->where('host_user_id', $hostId)->where('guest_user_id', $guestId)
            ->where('status', Status::Declined->value)
            ->where('responded_at', '>', Carbon::now()->subDays($this->rules->int('decline_cooldown_days')))
            ->exists();
    }

    /** A host runs one Hot Seat at a time. */
    public function hostBusy(int $hostId): bool
    {
        return Seat::query()->where('host_user_id', $hostId)
            ->whereIn('status', [Status::Invited->value, Status::Panel->value, Status::Live->value, Status::LastWord->value])
            ->exists();
    }

    /** The forum's cap on Hot Seats asked or running at once. */
    public function forumFull(): bool
    {
        return Seat::query()
            ->whereIn('status', [Status::Invited->value, Status::Panel->value, Status::Live->value, Status::LastWord->value])
            ->count() >= $this->rules->int('live_cap');
    }

    /** Already on two running panels, or roasted this guest of honor within the last week. */
    public function panelBusy(int $userId, int $guestId): bool
    {
        $running = Panelist::query()->where('user_id', $userId)->where('state', Panelist::ACCEPTED)
            ->whereHas('seat', fn (Builder $q) => $q->whereIn('status', [Status::Panel->value, Status::Live->value, Status::LastWord->value]))
            ->count();
        if ($running >= Rules::PANEL_RUNNING_MAX) {
            return true;
        }

        return Panelist::query()->where('user_id', $userId)->where('state', Panelist::ACCEPTED)
            ->whereHas('seat', fn (Builder $q) => $q->where('guest_user_id', $guestId)
                ->where('ended_at', '>', Carbon::now()->subDays(Rules::SAME_GUEST_DAYS)))
            ->exists();
    }

    /**
     * guestBusy() for many members in one query.
     *
     * @param list<int> $userIds
     * @return list<int> the busy ones
     */
    public function guestsBusy(array $userIds): array
    {
        $since = Carbon::now()->subDays($this->rules->int('guest_cooldown_days'));

        $busy = Seat::query()->whereIn('guest_user_id', $userIds)->where(fn (Builder $q) => $q
            ->whereIn('status', [Status::Invited->value, Status::Panel->value, Status::Live->value, Status::LastWord->value])
            ->orWhere(fn (Builder $c) => $c->where('status', Status::Closed->value)->where('ended_at', '>', $since)))
            ->distinct()->pluck('guest_user_id');

        return \ErnestDefoe\HotSeat\Ids::list($busy);
    }

    /**
     * panelBusy() for many members in two queries.
     *
     * @param list<int> $userIds
     * @return list<int> the busy ones
     */
    public function panelsBusy(array $userIds, int $guestId): array
    {
        $full = Panelist::query()->whereIn('user_id', $userIds)->where('state', Panelist::ACCEPTED)
            ->whereHas('seat', fn (Builder $q) => $q->whereIn('status', [Status::Panel->value, Status::Live->value, Status::LastWord->value]))
            ->groupBy('user_id')->havingRaw('COUNT(*) >= ?', [Rules::PANEL_RUNNING_MAX])->pluck('user_id');
        $recent = Panelist::query()->whereIn('user_id', $userIds)->where('state', Panelist::ACCEPTED)
            ->whereHas('seat', fn (Builder $q) => $q->where('guest_user_id', $guestId)->where('ended_at', '>', Carbon::now()->subDays(Rules::SAME_GUEST_DAYS)))
            ->pluck('user_id');

        return array_values(array_unique(\ErnestDefoe\HotSeat\Ids::list($full->merge($recent))));
    }
}
