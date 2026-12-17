<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Flarum\Database\AbstractModel;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An award given when a Hot Seat closes: tongs (top set), thick_skin (the guest of honor) or best_heckle.
 *
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property string $kind
 * @property int|null $remark_id
 * @property-read User $user
 */
class Award extends AbstractModel
{
    protected $table = 'hot_seat_awards';

    public $timestamps = false;

    protected $casts = ['event_id' => 'integer', 'user_id' => 'integer', 'remark_id' => 'integer'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
