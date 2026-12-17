<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Flarum\Database\AbstractModel;

/**
 * One member's "crosses a line" report on one remark (primary key: both).
 *
 * @property int $remark_id
 * @property int $user_id
 */
class Report extends AbstractModel
{
    protected $table = 'hot_seat_reports';

    public $timestamps = false;

    public $incrementing = false;
}
