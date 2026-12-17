<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\CarbonInterface;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something said in a Hot Seat: a panelist's set, a heckle, or the guest of honor's last word. Plain text,
 * kept in our own table so no other extension, search index or mail ever reads a held or hidden one.
 *
 * Status: held (waits for the host or staff), visible, hidden (by the guest of honor, reports or staff),
 * rejected (sent back).
 *
 * @property int $id
 * @property int $event_id
 * @property int|null $user_id
 * @property string $kind set|heckle|last_word
 * @property string $content
 * @property string $status
 * @property string|null $hidden_reason guest|reports|staff
 * @property int $burn_count
 * @property int $report_count
 * @property CarbonInterface $created_at
 * @property CarbonInterface|null $edited_at
 * @property CarbonInterface|null $approved_at
 * @property-read Seat $seat
 * @property bool|null $burned set by withViewer()
 * @property bool|null $reported set by withViewer()
 * @property-read User|null $user
 */
class Remark extends AbstractModel
{
    use ScopeVisibilityTrait;

    public const SET = 'set';
    public const HECKLE = 'heckle';
    public const LAST_WORD = 'last_word';

    public const HELD = 'held';
    public const VISIBLE = 'visible';
    public const HIDDEN = 'hidden';
    public const REJECTED = 'rejected';

    protected $table = 'hot_seat_remarks';

    protected $casts = [
        'event_id' => 'integer',
        'user_id' => 'integer',
        'burn_count' => 'integer',
        'report_count' => 'integer',
        'created_at' => 'datetime',
        'edited_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    /** @return BelongsTo<Seat, $this> */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class, 'event_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Burn, $this> */
    public function burns(): HasMany
    {
        return $this->hasMany(Burn::class, 'remark_id');
    }

    /** @return HasMany<Report, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'remark_id');
    }

    /**
     * Adds `burned` and `reported` for the actor as two EXISTS subqueries in the same SELECT.
     *
     * @param Builder<Remark> $query
     */
    public function scopeWithViewer(Builder $query, User $actor): void
    {
        $id = $actor->isGuest() ? 0 : $actor->id;
        $query->withExists([
            'burns as burned' => fn (Builder $b) => $b->where('user_id', $id),
            'reports as reported' => fn (Builder $r) => $r->where('user_id', $id),
        ]);
    }
}
