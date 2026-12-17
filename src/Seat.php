<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\CarbonInterface;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One Hot Seat: a guest of honor, a host and a panel. Who sees it is Access\ScopeSeatVisibility.
 *
 * @property int $id
 * @property int $guest_user_id
 * @property int|null $host_user_id
 * @property Status $status
 * @property int $length_hours
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $live_ends_at
 * @property CarbonInterface $last_word_ends_at
 * @property bool $heckles_enabled
 * @property string $wall_choice yes|ask|no
 * @property bool $on_wall
 * @property int $heat
 * @property CarbonInterface|null $responded_at
 * @property CarbonInterface|null $paused_at
 * @property CarbonInterface|null $ended_at
 * @property int|null $ended_by_user_id
 * @property CarbonInterface|null $wall_asked_at
 * @property CarbonInterface $created_at
 * @property-read User $guest
 * @property-read User|null $host
 * @property-read Collection<int, Panelist> $panelists
 * @property-read Collection<int, NoGo> $nogos
 * @property-read Collection<int, Award> $awards
 */
class Seat extends AbstractModel
{
    use ScopeVisibilityTrait;

    protected $table = 'hot_seat_events';

    protected $casts = [
        'guest_user_id' => 'integer',
        'host_user_id' => 'integer',
        'status' => Status::class,
        'length_hours' => 'integer',
        'starts_at' => 'datetime',
        'live_ends_at' => 'datetime',
        'last_word_ends_at' => 'datetime',
        'heckles_enabled' => 'boolean',
        'on_wall' => 'boolean',
        'heat' => 'integer',
        'responded_at' => 'datetime',
        'paused_at' => 'datetime',
        'ended_at' => 'datetime',
        'ended_by_user_id' => 'integer',
        'wall_asked_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guest_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    /** @return HasMany<Panelist, $this> */
    public function panelists(): HasMany
    {
        return $this->hasMany(Panelist::class, 'event_id');
    }

    /** @return HasMany<NoGo, $this> */
    public function nogos(): HasMany
    {
        return $this->hasMany(NoGo::class, 'event_id')->orderBy('position');
    }

    /** @return HasMany<Award, $this> */
    public function awards(): HasMany
    {
        return $this->hasMany(Award::class, 'event_id');
    }

    public function isGuest(User $actor): bool
    {
        return ! $actor->isGuest() && $this->guest_user_id === $actor->id;
    }

    public function isHost(User $actor): bool
    {
        return ! $actor->isGuest() && $this->host_user_id === $actor->id;
    }

    /** The actor's panel row, from the loaded relation. */
    public function panelistFor(User $actor): ?Panelist
    {
        return $actor->isGuest() ? null : $this->panelists->first(fn (Panelist $p): bool => $p->user_id === $actor->id);
    }

    /**
     * Moves from the status this copy was read with, only if nobody (the scheduler, another request) moved it
     * first: a conditional UPDATE. Re-reads the copy either way.
     *
     * @param array<string, mixed> $attributes
     */
    public function transition(Status $to, array $attributes = []): bool
    {
        $moved = self::query()->whereKey($this->id)->where('status', $this->status->value)
            ->update(['status' => $to->value, ...$attributes]) === 1;
        $this->reread();

        return $moved;
    }

    /** The row as it is now, keeping loaded relations (refresh() would query every one of them again). */
    public function reread(): void
    {
        $fresh = self::query()->find($this->id);
        if ($fresh !== null) {
            $this->setRawAttributes($fresh->getAttributes(), true);
        }
    }

    /**
     * Guest of honor, host, or a panelist who was asked (not pending, not declined).
     *
     * @param Builder<Seat> $query
     */
    public function scopeWhereParticipant(Builder $query, int $userId): void
    {
        $query->where(fn (Builder $q) => $q->where('hot_seat_events.guest_user_id', $userId)
            ->orWhere('hot_seat_events.host_user_id', $userId)
            ->orWhereIn('hot_seat_events.id', Panelist::query()->where('user_id', $userId)
                ->whereIn('state', [Panelist::INVITED, Panelist::ACCEPTED, Panelist::REMOVED])->select('event_id')));
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }
}
