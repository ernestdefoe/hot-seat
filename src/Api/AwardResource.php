<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Award;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;

/**
 * The `hot-seat-awards` type, only ever included with a Hot Seat the actor can see.
 *
 * @extends AbstractDatabaseResource<Award>
 */
class AwardResource extends AbstractDatabaseResource
{
    public function type(): string
    {
        return 'hot-seat-awards';
    }

    public function model(): string
    {
        return Award::class;
    }

    public function endpoints(): array
    {
        return [];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('kind'),
            Schema\Relationship\ToOne::make('user')->type('users')->includable(),
        ];
    }
}
