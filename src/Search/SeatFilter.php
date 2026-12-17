<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Search;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/** `filter[seat]=12`: one Hot Seat's remarks. */
/** @implements FilterInterface<DatabaseSearchState> */
class SeatFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'seat';
    }

    /** @param DatabaseSearchState $state */
    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $state->getQuery()->where('hot_seat_remarks.event_id', $negate ? '!=' : '=', $this->asInt($value));
    }
}
