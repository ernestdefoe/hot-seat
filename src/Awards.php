<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

/**
 * Given once, when a Hot Seat closes (never after a tap out): Golden Tongs for the set with the most Burns,
 * Thick Skin for the guest of honor who stayed the whole way, Best Heckle for the most-burned heckle.
 */
class Awards
{
    public function give(Seat $seat): void
    {
        $rows = [['event_id' => $seat->id, 'user_id' => $seat->guest_user_id, 'kind' => 'thick_skin', 'remark_id' => null]];
        foreach ([Remark::SET => 'tongs', Remark::HECKLE => 'best_heckle'] as $kind => $award) {
            $top = Remark::query()->where('event_id', $seat->id)->where('kind', $kind)->where('status', Remark::VISIBLE)
                ->where('burn_count', '>', 0)->whereNotNull('user_id')->orderByDesc('burn_count')->orderBy('id')->first(['id', 'user_id']);
            if ($top !== null) {
                $rows[] = ['event_id' => $seat->id, 'user_id' => (int) $top->user_id, 'kind' => $award, 'remark_id' => $top->id];
            }
        }
        // The unique key on (Hot Seat, award) makes a second run a no-op.
        Award::query()->insertOrIgnore($rows);
    }
}
