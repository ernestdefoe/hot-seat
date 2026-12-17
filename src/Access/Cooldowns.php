<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Ids;
use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\Status;
use Illuminate\Database\Eloquent\Builder;

/**
 * The waiting periods, read straight from the Hot Seats themselves: nothing to keep in step. The batch forms
 * serve the host's picker (a few queries for 25 members); the single forms are the same checks for one.
 */
class Cooldowns
{
    public function __construct(private readonly Rules $rules)
    {
    }

    /** Asked, running, or closed too recently to be asked again. Tapping out never counts against anyone. */
    public function guestBusy(int $userId): bool
    {
        return $this->guestsBusy([$userId]) !== [];
    }

    /**
     * @param list<int> $userIds
     * @return list<int> the busy ones
     */
    public function guestsBusy(array $userIds): array
    {
        $since = Carbon::now()->subDays($this->rules->int('guest_cooldown_days'));

        return Ids::list(Seat::query()->whereIn('guest_user_id', $userIds)->where(fn (Builder $q) => $q
            ->whereIn('status', Status::active())
            ->orWhere(fn (Builder $c) => $c->where('status', Status::Closed->value)->where('ended_at', '>', $since)))
            ->distinct()->pluck('guest_user_id'));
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
        return Seat::query()->where('host_user_id', $hostId)->whereIn('status', Status::active())->exists();
    }

    /** The forum's cap on Hot Seats asked or running at once. */
    public function forumFull(): bool
    {
        return Seat::query()->whereIn('status', Status::active())->count() >= $this->rules->int('live_cap');
    }

    /** Already on two running panels, or roasted this guest of honor within the last week. */
    public function panelBusy(int $userId, int $guestId): bool
    {
        return $this->panelsBusy([$userId], $guestId) !== [];
    }

    /**
     * @param list<int> $userIds
     * @return list<int> the busy ones
     */
    public function panelsBusy(array $userIds, int $guestId): array
    {
        $accepted = Panelist::query()->whereIn('user_id', $userIds)->where('state', Panelist::ACCEPTED);
        // At most one row per running panel each member sits on: counted here, not with a raw HAVING.
        $full = array_keys(array_filter(
            array_count_values(Ids::list((clone $accepted)->whereHas('seat', fn (Builder $q) => $q->whereIn('status', Status::running()))->pluck('user_id'))),
            fn (int $count): bool => $count >= Rules::PANEL_RUNNING_MAX,
        ));
        $recent = Ids::list((clone $accepted)->whereHas('seat', fn (Builder $q) => $q->where('guest_user_id', $guestId)
            ->where('ended_at', '>', Carbon::now()->subDays(Rules::SAME_GUEST_DAYS)))->pluck('user_id'));

        return array_values(array_unique([...$full, ...$recent]));
    }
}
