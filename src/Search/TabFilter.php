<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Search;

use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Status;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * `filter[tab]`: stage (live and last word), wall (closed, on the Ember Wall) or mine (every Hot Seat the
 * actor is part of, at any step). Visibility has already been applied by the searcher.
 */
/** @implements FilterInterface<DatabaseSearchState> */
class TabFilter implements FilterInterface
{
    public function getFilterKey(): string
    {
        return 'tab';
    }

    /** @param DatabaseSearchState $state */
    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $query = $state->getQuery();
        $actor = $state->getActor();
        match (is_string($value) ? $value : '') {
            'stage' => $query->whereIn('hot_seat_events.status', Status::onStage()),
            'wall' => $query->where('hot_seat_events.status', Status::Closed->value)->where('hot_seat_events.on_wall', true),
            'mine' => $query->where(fn (Builder $q) => $q->where('hot_seat_events.guest_user_id', $actor->id)
                ->orWhere('hot_seat_events.host_user_id', $actor->id)
                ->orWhereExists(fn (QueryBuilder $p) => $p->selectRaw('1')->from('hot_seat_panelists')
                    ->whereColumn('hot_seat_panelists.event_id', 'hot_seat_events.id')
                    ->where('hot_seat_panelists.user_id', $actor->id)
                    ->whereIn('hot_seat_panelists.state', [Panelist::INVITED, Panelist::ACCEPTED]))),
            default => null,
        };
    }
}
