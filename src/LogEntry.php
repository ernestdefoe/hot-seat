<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Flarum\Database\AbstractModel;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a Hot Seat's moderation log. A null user is the forum itself (the scheduler, auto-hide).
 *
 * @property int $id
 * @property int $event_id
 * @property int|null $user_id
 * @property string $action
 * @property int|null $remark_id
 * @property CarbonInterface $created_at
 * @property-read User|null $user
 */
class LogEntry extends AbstractModel
{
    protected $table = 'hot_seat_log';

    public $timestamps = false;

    protected $casts = ['event_id' => 'integer', 'user_id' => 'integer', 'remark_id' => 'integer', 'created_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function write(Seat $seat, ?User $actor, string $action, ?Remark $remark = null): void
    {
        $entry = new self();
        $entry->event_id = $seat->id;
        $entry->user_id = $actor?->id;
        $entry->action = $action;
        $entry->remark_id = $remark?->id;
        $entry->created_at = Carbon::now();
        $entry->save();
    }
}
