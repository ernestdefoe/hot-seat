<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Search;

use ErnestDefoe\HotSeat\Status;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;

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
            'mine' => $query->whereParticipant($actor->id),
            default => null,
        };
    }
}
