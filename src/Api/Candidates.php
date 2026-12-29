<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Access\Cooldowns;
use ErnestDefoe\HotSeat\Access\Eligibility;
use ErnestDefoe\HotSeat\Ids;
use ErnestDefoe\HotSeat\Pictures;
use Flarum\User\User;

/**
 * The host's picker: members whose username starts with what was typed and who could be asked right now.
 * Members who turned on "Never invite me", or who don't pass the trust bar or a cool-down, never appear.
 * Five queries however many match; the writer checks each pick again when the Hot Seat is started.
 */
class Candidates
{
    public function __construct(private readonly Eligibility $eligibility, private readonly Cooldowns $cooldowns, private readonly Pictures $pictures)
    {
    }

    /** @return list<array{id: int, username: string, displayName: string, avatarUrl: string|null}> */
    public function find(User $host, string $q, string $role, ?int $guestId): array
    {
        $role = $role === 'panel' ? 'panel' : 'seat';
        // A case-insensitive prefix match on every database (ILIKE on PostgreSQL), no leading wildcard. Only username
        // characters are kept, so the typed text can't add a wildcard of its own.
        $q = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $query = User::query()->with('groups')->whereLike('username', $q.'%', false)
            ->whereNotIn('id', $guestId !== null ? [$host->id, $guestId] : [$host->id])->orderBy('username')->limit(25);
        $this->eligibility->prefilter($query);
        $users = $query->get();
        if ($users->isEmpty()) {
            return [];
        }

        $allowed = $this->eligibility->allowedGroups($role);
        $ids = Ids::list($users->pluck('id'));
        $busy = $role === 'panel' ? $this->cooldowns->panelsBusy($ids, $guestId ?? 0) : $this->cooldowns->guestsBusy($ids);

        $out = [];
        foreach ($users as $user) {
            if (in_array($user->id, $busy, true) || $this->eligibility->refusalFor($user, $role, $allowed) !== null) {
                continue;
            }
            $out[] = ['id' => $user->id, 'username' => $user->username, 'displayName' => $user->display_name, 'avatarUrl' => $this->pictures->of($user)];
        }

        return array_slice($out, 0, 8);
    }
}
