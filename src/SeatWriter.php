<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use ErnestDefoe\HotSeat\Access\Cooldowns;
use ErnestDefoe\HotSeat\Access\Eligibility;
use ErnestDefoe\HotSeat\Access\Rules;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Starting a Hot Seat and the guest of honor's answer. Every check runs here, on the server, at every
 * step: an eligible member at invite time is checked again when they answer.
 */
class SeatWriter
{
    public function __construct(
        private readonly Rules $rules,
        private readonly Eligibility $eligibility,
        private readonly Cooldowns $cooldowns,
        private readonly Notifier $notifier,
        private readonly Refuse $refuse,
        private readonly Clock $clock,
        private readonly Locks $locks,
        private readonly ConnectionInterface $db,
    ) {
    }

    /**
     * Checks a new Hot Seat (guest, start time and length already filled from the request) and fills in the
     * rest. Holds the forum-wide start lock until started() runs, so two hosts can't pass the caps at once.
     *
     * @param mixed $panelIds the panel's member ids, from the request
     * @return list<User> the panel, for started()
     */
    public function prepare(User $host, Seat $seat, mixed $panelIds): array
    {
        if ($this->rules->killed()) {
            throw new PermissionDeniedException();
        }
        $this->locks->hold('start');

        try {
            [$panel, $starts] = $this->check($host, $seat, $panelIds);
        } catch (\Throwable $e) {
            // A refusal frees the lock at once: the next host gets the real answer, not "busy".
            $this->locks->release('start');

            throw $e;
        }

        $seat->host_user_id = $host->id;
        $seat->status = Status::Invited;
        $seat->starts_at = $starts;
        $seat->live_ends_at = $starts->copy()->addHours($seat->length_hours);
        $seat->last_word_ends_at = $starts->copy()->addHours($seat->length_hours + Rules::LAST_WORD_HOURS);
        $seat->created_at = Carbon::now();

        return $panel;
    }

    /**
     * Once saved: the panel (waiting for the guest of honor's yes), the log and the private invitation.
     *
     * @param list<User> $panel
     */
    public function started(User $host, Seat $seat, array $panel): void
    {
        Panelist::query()->insert(array_map(fn (User $u): array => ['event_id' => $seat->id, 'user_id' => $u->id, 'state' => Panelist::PENDING], $panel));
        $this->locks->release('start');
        LogEntry::write($seat, $host, 'created');
        $this->notifier->send($seat, 'seat', [$seat->guest_user_id], $host);
    }

    /** @return array{0: list<User>, 1: Carbon} */
    private function check(User $host, Seat $seat, mixed $panelIds): array
    {
        if ($this->cooldowns->hostBusy($host->id)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.host_busy');
        }
        if ($this->cooldowns->forumFull()) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.forum_full');
        }
        $guest = $this->guest($host, $seat->guest);

        return [$this->panel($host, $guest, $panelIds), $this->timing($seat->starts_at, $seat->length_hours)];
    }

    private function guest(User $host, ?User $guest): User
    {
        if (! $guest instanceof User || $guest->id === $host->id) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.pick_guest', [], 'guest');
        }
        if ($this->eligibility->refusal($guest, 'seat') !== null || $this->cooldowns->guestBusy($guest->id)
            || $this->cooldowns->hostTurnedDown($host->id, $guest->id)) {
            // One neutral sentence: never says whether it was the trust bar, a cool-down or their own setting.
            throw $this->refuse->because('ernestdefoe-hot-seat.api.unavailable', ['{name}' => $guest->display_name], 'guest');
        }

        return $guest;
    }

    /** @return list<User> */
    private function panel(User $host, User $guest, mixed $ids): array
    {
        $ids = is_array($ids) ? array_values(array_unique(Ids::list($ids))) : [];
        $ids = array_values(array_diff($ids, [$host->id, $guest->id]));
        $sizeError = $this->refuse->because('ernestdefoe-hot-seat.api.panel_size', ['{min}' => Rules::PANEL_MIN, '{max}' => Rules::PANEL_MAX], 'panelUserIds');
        if (count($ids) < Rules::PANEL_MIN || count($ids) > Rules::PANEL_MAX) {
            throw $sizeError;
        }
        // Batched: the permission once, the cool-downs in two queries, however big the panel.
        $users = User::query()->with('groups')->whereIn('id', $ids)->get();
        $allowed = $this->eligibility->allowedGroups('panel');
        $busy = $this->cooldowns->panelsBusy($ids, $guest->id);
        foreach ($users as $user) {
            if (in_array($user->id, $busy, true) || $this->eligibility->refusalFor($user, 'panel', $allowed) !== null) {
                throw $this->refuse->because('ernestdefoe-hot-seat.api.unavailable', ['{name}' => $user->display_name], 'panelUserIds');
            }
        }
        if ($users->count() !== count($ids)) {
            throw $sizeError;
        }

        return array_values($users->all());
    }

    private function timing(?CarbonInterface $starts, mixed $hours): Carbon
    {
        $starts = $starts !== null ? Carbon::instance($starts)->utc()->startOfMinute() : null;
        if ($starts === null || $starts->lt(Carbon::now()->addHour()) || $starts->gt(Carbon::now()->addDays(30))) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.starts_at', [], 'startsAt');
        }
        if (! in_array($hours, Rules::LENGTHS, true)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.length', [], 'lengthHours');
        }

        return $starts;
    }

    /** @param array<string, mixed> $input accept, agree, nogos, hecklesEnabled, wallChoice */
    public function respond(User $actor, Seat $seat, array $input): Seat
    {
        // Too late once its time has come, even if the scheduler hasn't moved it yet.
        if (! $seat->isGuest($actor) || $seat->status !== Status::Invited || $this->clock->due($seat)) {
            throw new PermissionDeniedException();
        }
        if (! Ids::flag($input['accept'] ?? false)) {
            return $this->decline($actor, $seat);
        }
        if (! Ids::flag($input['agree'] ?? false)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.agree', [], 'agree');
        }
        if ($this->eligibility->refusal($actor, 'seat') !== null) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.not_eligible');
        }
        $nogos = $this->nogos($input['nogos'] ?? []);
        $choice = in_array($input['wallChoice'] ?? null, ['yes', 'ask', 'no'], true) ? $input['wallChoice'] : 'ask';

        $moved = $this->db->transaction(function () use ($seat, $nogos, $input, $choice): bool {
            $heckles = ! array_key_exists('hecklesEnabled', $input) || Ids::flag($input['hecklesEnabled']);
            if (! $seat->transition(Status::Panel, ['responded_at' => Carbon::now(), 'heckles_enabled' => $heckles, 'wall_choice' => $choice])) {
                return false;
            }
            $seat->nogos()->createMany(array_map(fn (string $t, int $i): array => ['text' => $t, 'position' => $i], $nogos, array_keys($nogos)));
            Panelist::query()->where('event_id', $seat->id)->where('state', Panelist::PENDING)->update(['state' => Panelist::INVITED]);

            return true;
        });
        if (! $moved) {
            throw new PermissionDeniedException();
        }
        LogEntry::write($seat, $actor, 'accepted');
        $panel = Ids::list(Panelist::query()->where('event_id', $seat->id)->where('state', Panelist::INVITED)->pluck('user_id'));
        $this->notifier->send($seat, 'panel', $panel, $seat->host);

        return $seat;
    }

    private function decline(User $actor, Seat $seat): Seat
    {
        if (! $seat->transition(Status::Declined, ['responded_at' => Carbon::now(), 'ended_at' => Carbon::now()])) {
            throw new PermissionDeniedException();
        }
        LogEntry::write($seat, $actor, 'declined');
        $this->notifier->send($seat, 'declined', $seat->host_user_id !== null ? [$seat->host_user_id] : []);

        return $seat;
    }

    /** @return list<string> */
    private function nogos(mixed $raw): array
    {
        $list = is_array($raw) ? array_values(array_filter(array_map(fn ($t): string => is_string($t) ? trim(strip_tags($t)) : '', $raw), fn (string $t): bool => $t !== '')) : [];
        if (count($list) > Rules::NOGO_MAX) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.nogo_count', ['{max}' => Rules::NOGO_MAX], 'nogos');
        }
        foreach ($list as $text) {
            if (mb_strlen($text) > Rules::NOGO_LENGTH) {
                throw $this->refuse->because('ernestdefoe-hot-seat.api.nogo_length', ['{max}' => Rules::NOGO_LENGTH], 'nogos');
            }
        }

        return $list;
    }

    /** @param array<string, mixed> $input accept, agree */
    public function panelRespond(User $actor, Seat $seat, array $input): Seat
    {
        $row = $seat->panelistFor($actor);
        if ($row === null || $row->state !== Panelist::INVITED || $seat->status !== Status::Panel) {
            throw new PermissionDeniedException();
        }
        $accept = Ids::flag($input['accept'] ?? false);
        if ($accept && ! Ids::flag($input['agree'] ?? false)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.agree', [], 'agree');
        }
        if ($accept && ($this->eligibility->refusal($actor, 'panel') !== null || $this->cooldowns->panelBusy($actor->id, $seat->guest_user_id))) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.not_eligible');
        }
        // Conditional on the row's state, so a double click can't answer twice.
        $changed = Panelist::query()->whereKey($row->id)->where('state', Panelist::INVITED)
            ->update(['state' => $accept ? Panelist::ACCEPTED : Panelist::DECLINED, 'responded_at' => Carbon::now()]);
        if ($changed !== 1) {
            throw new PermissionDeniedException();
        }
        LogEntry::write($seat, $actor, $accept ? 'panel_yes' : 'panel_no');

        return $seat;
    }
}
