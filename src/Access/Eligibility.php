<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use ErnestDefoe\HotSeat\Ids;
use Flarum\Group\Group;
use Flarum\Group\Permission;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The trust bar, checked on the server for every step: being invited (guest of honor or panel), accepting,
 * heckling and reporting. Returns why not as a short reason, or null.
 */
class Eligibility
{
    public const PREFERENCE = 'hotSeatNever';

    public function __construct(private readonly Rules $rules)
    {
    }

    /** @param 'seat'|'panel'|'heckle' $role */
    public function refusal(User $user, string $role): ?string
    {
        if ($user->isGuest() || ! $user->is_email_confirmed) {
            return 'trust';
        }
        $permission = $role === 'heckle' ? 'ernestdefoe-hot-seat.heckle' : 'ernestdefoe-hot-seat.takePart';
        if (! $user->hasPermission($permission)) {
            return 'permission';
        }
        if ($role !== 'heckle' && $user->getPreference(self::PREFERENCE) === true) {
            return 'never';
        }

        return $this->trustRefusal($user);
    }

    private function trustRefusal(User $user): ?string
    {
        $joined = $user->joined_at;
        if (! $joined instanceof CarbonInterface || $joined->gt(Carbon::now()->subDays($this->rules->int('min_age_days')))) {
            return 'trust';
        }
        if ((int) $user->comment_count < $this->rules->int('min_posts')) {
            return 'trust';
        }
        // flarum/suspend's column, when the forum has it: a suspension that ended recently still counts.
        $suspended = Ids::time($user->getAttribute('suspended_until'));
        if ($suspended !== null && $suspended->gt(Carbon::now()->subDays($this->rules->int('clean_days')))) {
            return 'trust';
        }

        return null;
    }

    /**
     * The same bar as SQL, for the host's picker: confirmed, old enough, enough posts. The picker still runs
     * refusalFor() on each row for the parts that aren't columns.
     *
     * @param Builder<User> $query
     */
    public function prefilter(Builder $query): void
    {
        $query->where('is_email_confirmed', true)
            ->where('joined_at', '<=', Carbon::now()->subDays($this->rules->int('min_age_days')))
            ->where('comment_count', '>=', $this->rules->int('min_posts'));
    }

    /**
     * refusal() for many members with their groups loaded: the permission is read once, not per member.
     *
     * @param list<int> $allowedGroups from allowedGroups()
     */
    public function refusalFor(User $user, string $role, array $allowedGroups): ?string
    {
        if (! $user->is_email_confirmed) {
            return 'trust';
        }
        $groups = [...Ids::list($user->groups->pluck('id')), Group::MEMBER_ID];
        if (! in_array(Group::ADMINISTRATOR_ID, $groups, true) && array_intersect($groups, $allowedGroups) === []) {
            return 'permission';
        }
        if ($role !== 'heckle' && $user->getPreference(self::PREFERENCE) === true) {
            return 'never';
        }

        return $this->trustRefusal($user);
    }

    /** @return list<int> */
    public function allowedGroups(string $role): array
    {
        $permission = $role === 'heckle' ? 'ernestdefoe-hot-seat.heckle' : 'ernestdefoe-hot-seat.takePart';

        return Ids::list(Permission::query()->where('permission', $permission)->pluck('group_id'));
    }
}
