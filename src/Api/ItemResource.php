<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Event\ItemCreated;
use ErnestDefoe\HotSeat\Item;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `hot-seat-items` type.
 *
 * GET    /api/hot-seat-items        everyone's, newest first, with their authors
 * GET    /api/hot-seat-items/{id}
 * POST   /api/hot-seat-items        {attributes.title}, with the create permission
 * DELETE /api/hot-seat-items/{id}   the owner (ItemPolicy) or an administrator
 *
 * @extends AbstractDatabaseResource<Item>
 */
class ItemResource extends AbstractDatabaseResource
{
    public function __construct(private readonly SettingsRepositoryInterface $settings)
    {
    }

    public function type(): string
    {
        return 'hot-seat-items';
    }

    public function model(): string
    {
        return Item::class;
    }

    /** @param Builder<Item> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            // The authors' groups too: the user serializer reads them, once per author otherwise.
            Endpoint\Index::make()
                ->defaultInclude(['user'])
                ->eagerLoad(['user.groups'])
                ->defaultSort('-createdAt')
                ->paginate(20, 50),
            Endpoint\Show::make()
                ->defaultInclude(['user']),
            Endpoint\Create::make()
                ->authenticated()
                ->can('ernestdefoe-hot-seat.create')
                ->defaultInclude(['user']),
            Endpoint\Delete::make()
                ->authenticated()
                ->can('delete'),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('title')
                ->requiredOnCreate()
                ->writableOnCreate()
                ->minLength(1)
                ->maxLength($this->titleMaxLength()),
            Schema\DateTime::make('createdAt')
                ->property('created_at'),
            Schema\Boolean::make('canDelete')
                ->get(fn (Item $item, Context $context): bool => $context->getActor()->can('delete', $item)),
            Schema\Relationship\ToOne::make('user')
                ->type('users')
                ->includable(),
        ];
    }

    /** @return list<SortColumn> */
    public function sorts(): array
    {
        return [
            SortColumn::make('createdAt'),
        ];
    }

    /** The admin's setting, kept within the column's 200 characters. */
    private function titleMaxLength(): int
    {
        $value = $this->settings->get('ernestdefoe-hot-seat.title_max_length');

        return max(1, min(200, is_numeric($value) ? (int) $value : 0));
    }

    /** @param Context $context */
    public function creating(object $model, BaseContext $context): ?object
    {
        $model->user_id = $context->getActor()->id;
        $model->created_at = Carbon::now();

        return $model;
    }

    /** @param Context $context */
    public function created(object $model, BaseContext $context): ?object
    {
        // Dispatched by core once this hook returns, with the actor.
        $model->raise(new ItemCreated($model, $context->getActor()));

        return $model;
    }
}
