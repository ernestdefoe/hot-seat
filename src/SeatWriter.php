<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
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
        private readonly ConnectionInterface $db,
    ) {
    }

    /** @param array<string, mixed> $input guestId, panelIds, startsAt, lengthHours */
    public function create(User $host, array $input): Seat
    {
        if (! $host->hasPermission('ernestdefoe-hot-seat.host') || $this->rules->killed()) {
            throw new PermissionDeniedException();
        }
        if ($this->cooldowns->hostBusy($host->id)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.host_busy');
        }
        if ($this->cooldowns->forumFull()) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.forum_full');
        }
        $guest = $this->guest($host, $input['guestId'] ?? null);
        $panel = $this->panel($host, $guest, $input['panelIds'] ?? null);
        [$starts, $hours] = $this->timing($input['startsAt'] ?? null, $input['lengthHours'] ?? null);

        $seat = new Seat();
        $seat->guest_user_id = $guest->id;
        $seat->host_user_id = $host->id;
        $seat->status = Status::Invited;
        $seat->length_hours = $hours;
        $seat->starts_at = $starts;
        $seat->live_ends_at = $starts->copy()->addHours($hours);
        $seat->last_word_ends_at = $starts->copy()->addHours($hours + Rules::LAST_WORD_HOURS);
        $seat->created_at = Carbon::now();

        $this->db->transaction(function () use ($seat, $panel) {
            $seat->save();
            Panelist::query()->insert(array_map(fn (User $u): array => ['event_id' => $seat->id, 'user_id' => $u->id, 'state' => Panelist::PENDING], $panel));
        });
        LogEntry::write($seat, $host, 'created');
        $this->notifier->send($seat, 'seat', [$guest->id], $host);

        return $seat;
    }

    private function guest(User $host, mixed $id): User
    {
        $guest = is_numeric($id) ? User::query()->find((int) $id) : null;
        if (! $guest instanceof User || $guest->id === $host->id) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.pick_guest', [], 'guestId');
        }
        if ($this->eligibility->refusal($guest, 'seat') !== null || $this->cooldowns->guestBusy($guest->id)
            || $this->cooldowns->hostTurnedDown($host->id, $guest->id)) {
            // One neutral sentence: never says whether it was the trust bar, a cool-down or their own setting.
            throw $this->refuse->because('ernestdefoe-hot-seat.api.unavailable', ['{name}' => $guest->display_name], 'guestId');
        }

        return $guest;
    }

    /** @return list<User> */
    private function panel(User $host, User $guest, mixed $ids): array
    {
        $ids = is_array($ids) ? array_values(array_unique(Ids::list($ids))) : [];
        $ids = array_values(array_diff($ids, [$host->id, $guest->id]));
        if (count($ids) < Rules::PANEL_MIN || count($ids) > Rules::PANEL_MAX) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.panel_size', ['{min}' => Rules::PANEL_MIN, '{max}' => Rules::PANEL_MAX], 'panelIds');
        }
        // Batched: the permission once, the cool-downs in two queries, however big the panel.
        $users = User::query()->with('groups')->whereIn('id', $ids)->get();
        $allowed = $this->eligibility->allowedGroups('panel');
        $busy = $this->cooldowns->panelsBusy($ids, $guest->id);
        foreach ($users as $user) {
            if (in_array($user->id, $busy, true) || $this->eligibility->refusalFor($user, 'panel', $allowed) !== null) {
                throw $this->refuse->because('ernestdefoe-hot-seat.api.unavailable', ['{name}' => $user->display_name], 'panelIds');
            }
        }
        if ($users->count() !== count($ids)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.panel_size', ['{min}' => Rules::PANEL_MIN, '{max}' => Rules::PANEL_MAX], 'panelIds');
        }

        return array_values($users->all());
    }

    /** @return array{0: Carbon, 1: int} */
    private function timing(mixed $startsAt, mixed $hours): array
    {
        $starts = is_string($startsAt) && strtotime($startsAt) !== false ? Carbon::parse($startsAt)->utc()->startOfMinute() : null;
        if ($starts === null || $starts->lt(Carbon::now()->addHour()) || $starts->gt(Carbon::now()->addDays(30))) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.starts_at', [], 'startsAt');
        }
        $hours = is_numeric($hours) ? (int) $hours : 0;
        if (! in_array($hours, Rules::LENGTHS, true)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.length', [], 'lengthHours');
        }

        return [$starts, $hours];
    }

    /** @param array<string, mixed> $input accept, agree, nogos, hecklesEnabled, wallChoice */
    public function respond(User $actor, Seat $seat, array $input): Seat
    {
        if (! $seat->isGuest($actor) || $seat->status !== Status::Invited) {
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

        $this->db->transaction(function () use ($seat, $nogos, $input, $choice) {
            $seat->status = Status::Panel;
            $seat->responded_at = Carbon::now();
            $seat->heckles_enabled = ! array_key_exists('hecklesEnabled', $input) || Ids::flag($input['hecklesEnabled']);
            $seat->wall_choice = $choice;
            $seat->save();
            $seat->nogos()->createMany(array_map(fn (string $t, int $i): array => ['text' => $t, 'position' => $i], $nogos, array_keys($nogos)));
            Panelist::query()->where('event_id', $seat->id)->where('state', Panelist::PENDING)->update(['state' => Panelist::INVITED]);
        });
        LogEntry::write($seat, $actor, 'accepted');
        $panel = Ids::list(Panelist::query()->where('event_id', $seat->id)->where('state', Panelist::INVITED)->pluck('user_id'));
        $this->notifier->send($seat, 'panel', $panel, $seat->host);

        return $seat;
    }

    private function decline(User $actor, Seat $seat): Seat
    {
        $seat->status = Status::Declined;
        $seat->responded_at = Carbon::now();
        $seat->ended_at = Carbon::now();
        $seat->save();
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
            if (mb_strlen($text) > 120) {
                throw $this->refuse->because('ernestdefoe-hot-seat.api.nogo_length', ['{max}' => 120], 'nogos');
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
        $row->state = $accept ? Panelist::ACCEPTED : Panelist::DECLINED;
        $row->responded_at = Carbon::now();
        $row->save();
        LogEntry::write($seat, $actor, $accept ? 'panel_yes' : 'panel_no');

        return $seat;
    }
}
