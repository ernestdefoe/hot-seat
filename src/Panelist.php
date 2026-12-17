<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\CarbonInterface;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member asked onto a Hot Seat's panel. State: invited, accepted, declined or removed.
 *
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property string $state
 * @property CarbonInterface|null $responded_at
 * @property-read User $user
 * @property-read Seat $seat
 */
class Panelist extends AbstractModel
{
    use ScopeVisibilityTrait;

    /** Asked by the host, waiting for the guest of honor's yes before the invitation goes out. */
    public const PENDING = 'pending';
    public const INVITED = 'invited';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';
    public const REMOVED = 'removed';

    protected $table = 'hot_seat_panelists';

    public $timestamps = false;

    protected $casts = [
        'event_id' => 'integer',
        'user_id' => 'integer',
        'responded_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Seat, $this> */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class, 'event_id');
    }
}
