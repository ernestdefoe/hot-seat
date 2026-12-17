<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Panelist;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `hot-seat-panelists` type, only ever included with a Hot Seat (no endpoints of its own).
 *
 * @extends AbstractDatabaseResource<Panelist>
 */
class PanelistResource extends AbstractDatabaseResource
{
    public function type(): string
    {
        return 'hot-seat-panelists';
    }

    public function model(): string
    {
        return Panelist::class;
    }

    /** @param Builder<Panelist> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('state'),
            Schema\Relationship\ToOne::make('user')->type('users')->includable(),
        ];
    }
}
