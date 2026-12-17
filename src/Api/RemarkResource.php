<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Access\Gate;
use ErnestDefoe\HotSeat\Moderation;
use ErnestDefoe\HotSeat\Remark;
use ErnestDefoe\HotSeat\RemarkWriter;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\User\Exception\PermissionDeniedException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `hot-seat-remarks` type: sets, heckles and last words.
 *
 * GET  /api/hot-seat-remarks?filter[seat]=12      oldest first, 50 a page
 * POST /api/hot-seat-remarks                      {kind, content} + relationships.seat
 * POST /api/hot-seat-remarks/{id}/edit            {content}: a held set, once
 * POST /api/hot-seat-remarks/{id}/review          {approve}: host or staff
 * POST /api/hot-seat-remarks/{id}/hide | /restore
 * POST /api/hot-seat-remarks/{id}/report
 * POST /api/hot-seat-remarks/{id}/burn            {on}
 *
 * @extends AbstractDatabaseResource<Remark>
 */
class RemarkResource extends AbstractDatabaseResource
{
    public function __construct(private readonly RemarkWriter $writer, private readonly Moderation $moderation, private readonly Gate $gate)
    {
    }

    public function type(): string
    {
        return 'hot-seat-remarks';
    }

    public function model(): string
    {
        return Remark::class;
    }

    /** @param Builder<Remark> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        /** @var Context $context */
        $query->whereVisibleTo($context->getActor())->withViewer($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['user'])
                ->eagerLoad(['user.groups', 'seat'])
                ->defaultSort('createdAt')
                ->paginate(50, 100),
            Endpoint\Create::make()
                ->authenticated()
                ->defaultInclude(['user']),
            $this->act('edit', fn (Context $c, Remark $r) => $this->writer->edit($c->getActor(), $r, $this->input($c)['content'] ?? null)),
            $this->act('review', fn (Context $c, Remark $r) => $this->moderation->review($c->getActor(), $r, (bool) ($this->input($c)['approve'] ?? false))),
            $this->act('hide', fn (Context $c, Remark $r) => $this->moderation->hide($c->getActor(), $r)),
            $this->act('restore', fn (Context $c, Remark $r) => $this->moderation->restore($c->getActor(), $r)),
            $this->act('report', fn (Context $c, Remark $r) => $this->moderation->report($c->getActor(), $r)),
            $this->act('burn', fn (Context $c, Remark $r) => $this->moderation->burn($c->getActor(), $r, (bool) ($this->input($c)['on'] ?? false))),
        ];
    }

    /** POST /{id}/<name>: signed in, on a remark the actor can see; answers with the remark as it is now. */
    private function act(string $name, \Closure $action): Endpoint\Endpoint
    {
        return Endpoint\Endpoint::make($name)
            ->route('POST', '/{id}/'.$name)
            ->authenticated()
            ->defaultInclude(['user'])
            ->action(function (Context $c) use ($action) {
                if (! $c->model instanceof Remark) {
                    throw new PermissionDeniedException();
                }
                $remark = $action($c, $c->model);
                if (! $remark instanceof Remark) {
                    throw new PermissionDeniedException();
                }
                $fresh = Remark::query()->whereKey($remark->id)->whereVisibleTo($c->getActor())->withViewer($c->getActor())->first();

                // Hidden from the actor by their own action (a guest of honor's hide stays visible to them): say so plainly.
                return $fresh ?? throw new PermissionDeniedException();
            });
    }

    /** @return array<string, mixed> */
    private function input(Context $context): array
    {
        $attributes = Arr::get($context->body() ?? [], 'data.attributes');

        return is_array($attributes) ? array_filter($attributes, 'is_string', ARRAY_FILTER_USE_KEY) : [];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('kind')->writableOnCreate()->requiredOnCreate()->in([Remark::SET, Remark::HECKLE, Remark::LAST_WORD]),
            // Length and emptiness are checked by RemarkWriter, by kind.
            Schema\Str::make('content')->writableOnCreate()->requiredOnCreate()->maxLength(2000),
            Schema\Str::make('status')->get(fn (Remark $r, Context $c): string => $this->status($r, $c)),
            Schema\Str::make('hiddenReason')->property('hidden_reason')
                ->visible(fn (Remark $r, Context $c): bool => $this->gate->runs($c->getActor(), $r->seat) || $r->seat->isGuest($c->getActor())),
            Schema\Integer::make('burnCount')->property('burn_count'),
            Schema\Boolean::make('burned')->get(fn (Remark $r): bool => (bool) $r->burned),
            Schema\Boolean::make('reported')->get(fn (Remark $r): bool => (bool) $r->reported),
            Schema\DateTime::make('createdAt')->property('created_at'),
            Schema\DateTime::make('editedAt')->property('edited_at'),
            Schema\Relationship\ToOne::make('seat')->type('hot-seats')->writableOnCreate()->requiredOnCreate(),
            Schema\Relationship\ToOne::make('user')->type('users')->includable(),
        ];
    }

    /**
     * A guest of honor's hide is quiet: its author still sees the remark as posted, never told it was hidden.
     */
    private function status(Remark $remark, Context $context): string
    {
        $actor = $context->getActor();
        $quiet = $remark->status === Remark::HIDDEN && $remark->hidden_reason === 'guest' && $remark->user_id === $actor->id
            && ! $this->gate->runs($actor, $remark->seat);

        return $quiet ? Remark::VISIBLE : $remark->status;
    }

    /** @return list<SortColumn> */
    public function sorts(): array
    {
        return [SortColumn::make('createdAt')];
    }

    /** @param Context $context */
    public function creating(object $model, BaseContext $context): ?object
    {
        $this->writer->prepare($context->getActor(), $model);

        return $model;
    }

    /** @param Context $context */
    public function created(object $model, BaseContext $context): ?object
    {
        $this->writer->after($context->getActor(), $model);

        return $model;
    }
}
