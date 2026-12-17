<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\CarbonInterface;
use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\Foundation\EventGeneratorTrait;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member's item. Visible to everyone; other extensions can narrow that with
 * Extend\ModelVisibility(Item::class), which every list and notification respects.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property CarbonInterface $created_at
 * @property-read User|null $user
 */
class Item extends AbstractModel
{
    use EventGeneratorTrait;
    use ScopeVisibilityTrait;

    protected $table = 'hot_seat_items';

    protected $casts = [
        'user_id' => 'integer',
        'created_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
