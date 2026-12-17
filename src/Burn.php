<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Flarum\Database\AbstractModel;

/**
 * One member's Burn on one remark (primary key: both).
 *
 * @property int $remark_id
 * @property int $user_id
 */
class Burn extends AbstractModel
{
    protected $table = 'hot_seat_burns';

    public $timestamps = false;

    public $incrementing = false;
}
