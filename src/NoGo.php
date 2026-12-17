<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Flarum\Database\AbstractModel;

/**
 * One topic the guest of honor put off limits.
 *
 * @property int $id
 * @property int $event_id
 * @property string $text
 * @property int $position
 */
class NoGo extends AbstractModel
{
    protected $table = 'hot_seat_nogos';

    public $timestamps = false;

    protected $casts = ['event_id' => 'integer', 'position' => 'integer'];

    protected $fillable = ['text', 'position'];
}
