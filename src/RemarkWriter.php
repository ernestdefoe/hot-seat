<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Access\Eligibility;
use ErnestDefoe\HotSeat\Access\Gate;
use ErnestDefoe\HotSeat\Access\Rules;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;

/**
 * Posting: sets (held for the host or staff), heckles (rate limited, live at once unless a hold word
 * matches) and the guest of honor's last word. Plain text only.
 */
class RemarkWriter
{
    public function __construct(
        private readonly Rules $rules,
        private readonly Gate $gate,
        private readonly Eligibility $eligibility,
        private readonly Notifier $notifier,
        private readonly Refuse $refuse,
        private readonly Locks $locks,
    ) {
    }

    /**
     * Checks a new remark (kind, content and Hot Seat already filled from the request) and gives it its
     * author, status and time. Throws the sentence the member sees when it can't be posted.
     */
    public function prepare(User $actor, Remark $remark): void
    {
        $seat = $remark->seat;
        if (! $seat instanceof Seat || $actor->isGuest()) {
            throw new PermissionDeniedException();
        }
        $seat->loadMissing('panelists');
        // Held until after(): one set each, the heckle cool-down and the last-word cap can't be raced.
        $this->locks->hold("post.$seat->id.$actor->id");

        try {
            $kind = $remark->kind;
            $remark->content = $this->clean($remark->content ?? null, $kind === Remark::HECKLE ? Rules::HECKLE_MAX : Rules::SET_MAX);
            $remark->status = match ($kind) {
                Remark::SET => $this->checkSet($actor, $seat),
                Remark::HECKLE => $this->checkHeckle($actor, $seat, $remark->content),
                Remark::LAST_WORD => $this->checkLastWord($actor, $seat),
                default => throw $this->refuse->because('ernestdefoe-hot-seat.api.closed'),
            };
        } catch (\Throwable $e) {
            // A refusal frees the lock at once, so a retry gets the real reason, not "busy".
            $this->locks->release("post.$seat->id.$actor->id");

            throw $e;
        }
        $remark->user_id = $actor->id;
        $remark->created_at = Carbon::now();
    }

    /** Once saved: a held one is logged and the host (or, with no host, staff) is told. */
    public function after(User $actor, Remark $remark): void
    {
        $this->locks->release("post.$remark->event_id.$actor->id");
        if ($remark->status === Remark::HELD) {
            $seat = $remark->seat;
            LogEntry::write($seat, $actor, 'held', $remark);
            $this->notifier->send($seat, 'set_held', $seat->host_user_id !== null ? [$seat->host_user_id] : $this->notifier->staff(), $actor, $remark);
        }
    }

    private function clean(mixed $content, int $max): string
    {
        $text = is_string($content) ? trim(str_replace("\r\n", "\n", $content)) : '';
        if ($text === '') {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.empty', [], 'content');
        }
        if (mb_strlen($text) > $max) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.too_long', ['{max}' => $max], 'content');
        }

        return $text;
    }

    private function checkSet(User $actor, Seat $seat): string
    {
        if (! $this->gate->open($seat, Status::Live) || ! $this->gate->acceptedPanelist($actor, $seat)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.closed');
        }
        if ($this->hasSet($actor, $seat)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.one_set');
        }

        return Remark::HELD;
    }

    private function checkHeckle(User $actor, Seat $seat, string $text): string
    {
        if (! $this->gate->open($seat, Status::Live) || ! $seat->heckles_enabled) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.closed');
        }
        if ($this->eligibility->refusal($actor, 'heckle') !== null) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.not_eligible');
        }
        $wait = $this->heckleWait($actor, $seat);
        if ($wait > 0) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.slow_down', ['{seconds}' => $wait], 'content');
        }
        $lower = mb_strtolower($text);
        foreach ($this->rules->holdWords() as $word) {
            if (str_contains($lower, $word)) {
                return Remark::HELD;
            }
        }

        return Remark::VISIBLE;
    }

    /** The actor has a set in this Hot Seat that wasn't sent back: one each. */
    public function hasSet(User $actor, Seat $seat): bool
    {
        return Remark::query()->where('event_id', $seat->id)->where('user_id', $actor->id)->where('kind', Remark::SET)
            ->whereIn('status', [Remark::HELD, Remark::VISIBLE, Remark::HIDDEN])->exists();
    }

    /** Seconds until the actor may heckle again in this Hot Seat; 0 when they may now. */
    public function heckleWait(User $actor, Seat $seat): int
    {
        $last = Ids::time(Remark::query()->where('user_id', $actor->id)->where('event_id', $seat->id)->where('kind', Remark::HECKLE)->max('created_at'));
        $next = $last?->addMinutes($this->rules->int('heckle_minutes'));

        return $next !== null && $next->isFuture() ? max(1, (int) ceil(Carbon::now()->diffInSeconds($next, true))) : 0;
    }

    private function checkLastWord(User $actor, Seat $seat): string
    {
        if (! $seat->isGuest($actor) || ! $this->gate->open($seat, Status::LastWord)) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.closed');
        }
        if (Remark::query()->where('event_id', $seat->id)->where('kind', Remark::LAST_WORD)->count() >= Rules::LAST_WORD_MAX) {
            throw $this->refuse->because('ernestdefoe-hot-seat.api.last_word_max');
        }

        return Remark::VISIBLE;
    }

    /** A panelist may change a held set once, before anyone sees it. */
    public function edit(User $actor, Remark $remark, mixed $content): Remark
    {
        if ($remark->user_id !== $actor->id || $remark->kind !== Remark::SET || $remark->status !== Remark::HELD || $remark->edited_at !== null) {
            throw new PermissionDeniedException();
        }
        // Conditional: if the host approved it a moment ago, the text they saw is the text that goes public.
        $changed = Remark::query()->whereKey($remark->id)->where('status', Remark::HELD)->whereNull('edited_at')
            ->update(['content' => $this->clean($content, Rules::SET_MAX), 'edited_at' => Carbon::now()]);
        if ($changed !== 1) {
            throw new PermissionDeniedException();
        }

        return $remark;
    }
}
