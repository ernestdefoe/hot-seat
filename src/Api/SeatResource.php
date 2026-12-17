<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Access\Gate;
use ErnestDefoe\HotSeat\Clock;
use ErnestDefoe\HotSeat\Controls;
use ErnestDefoe\HotSeat\Job\CatchUp;
use ErnestDefoe\HotSeat\LogEntry;
use ErnestDefoe\HotSeat\Seat;
use ErnestDefoe\HotSeat\SeatWriter;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Sort\SortColumn;
use Flarum\User\Exception\PermissionDeniedException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laminas\Diactoros\Response\JsonResponse;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `hot-seats` type.
 *
 * GET  /api/hot-seats?filter[tab]=stage|wall|mine&sort=-heat|-startsAt|liveEndsAt
 * GET  /api/hot-seats/{id}
 * POST /api/hot-seats                            host: {startsAt, lengthHours, panelUserIds} + relationships.guest
 * GET  /api/hot-seats/candidates?filter[q]=&filter[role]=seat|panel&filter[guest]=
 * POST /api/hot-seats/{id}/respond               guest of honor: {accept, agree, nogos, hecklesEnabled, wallChoice}
 * POST /api/hot-seats/{id}/panel                 panelist: {accept, agree}
 * POST /api/hot-seats/{id}/tap-out
 * POST /api/hot-seats/{id}/pause                 {paused}
 * POST /api/hot-seats/{id}/heckles               {on}
 * POST /api/hot-seats/{id}/remove-panelist       {userId}
 * POST /api/hot-seats/{id}/wall                  {choice: yes|ask|no}
 * GET  /api/hot-seats/{id}/log                   host and staff
 *
 * @extends AbstractDatabaseResource<Seat>
 */
class SeatResource extends AbstractDatabaseResource
{
    use SeatFields;
    use ReadsInput;

    /** @var \WeakMap<Seat, list<\Flarum\User\User>> the panel checked in creating(), saved in created() */
    private \WeakMap $panels;

    /** @var \WeakMap<Seat, mixed> panelUserIds from the request, until creating() checks them */
    private \WeakMap $panelInput;

    /** Built on every API request: these construct without touching the database. */
    public function __construct(
        private readonly SeatWriter $writer,
        private readonly Controls $controls,
        private readonly Candidates $candidates,
        private readonly Viewer $viewer,
        private readonly Gate $gate,
        private readonly Clock $clock,
        private readonly Queue $queue,
        private readonly Repository $cache,
    ) {
        $this->panels = new \WeakMap();
        $this->panelInput = new \WeakMap();
    }

    public function type(): string
    {
        return 'hot-seats';
    }

    public function model(): string
    {
        return Seat::class;
    }

    /** @param Builder<Seat> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    /** @param BaseContext $context */
    public function find(string $id, BaseContext $context): ?object
    {
        $seat = $context instanceof Context ? parent::find($id, $context) : null;
        // The scheduler is behind: queue the step (once a minute at most, however many people open the page).
        if ($seat instanceof Seat && $this->clock->due($seat) && $this->cache->add("ernestdefoe-hot-seat.catch-up.$seat->id", 1, 60)) {
            $this->queue->push(new CatchUp($seat->id));
            // On a sync queue it has run already: show it.
            $seat->refresh();
        }

        return $seat;
    }

    public function endpoints(): array
    {
        return [
            // Static paths first: FastRoute refuses one shadowed by /{id}.
            // Not a resource: a short list of who could be asked right now, for the host's picker only.
            Endpoint\Endpoint::make('candidates')
                ->route('GET', '/candidates')
                ->authenticated()
                ->can('ernestdefoe-hot-seat.host')
                ->action(function (Context $c): array {
                    // Under filter[]: JSON:API refuses any other query parameter.
                    $p = $c->request->getQueryParams()['filter'] ?? [];
                    $p = is_array($p) ? $p : [];
                    $q = is_string($p['q'] ?? null) ? $p['q'] : '';
                    $role = ($p['role'] ?? null) === 'panel' ? 'panel' : 'seat';

                    return $this->candidates->find($c->getActor(), $q, $role, is_numeric($p['guest'] ?? null) ? (int) $p['guest'] : null);
                })
                ->response(fn (Context $c, array $users) => new JsonResponse(['users' => $users])),
            Endpoint\Index::make()
                ->defaultInclude(['guest', 'panelists', 'panelists.user'])
                ->eagerLoad(['guest.groups', 'panelists.user.groups'])
                ->paginate(20, 50),
            Endpoint\Create::make()
                ->authenticated()
                ->can('ernestdefoe-hot-seat.host'),
            Endpoint\Show::make()
                ->defaultInclude(['guest', 'host', 'panelists', 'panelists.user', 'awards', 'awards.user'])
                ->eagerLoad(['nogos', 'guest.groups', 'host.groups', 'panelists.user.groups', 'awards.user.groups']),
            $this->post('respond', '/{id}/respond', fn (Context $c) => $this->writer->respond($c->getActor(), $this->seat($c), $this->input($c))),
            $this->post('panel', '/{id}/panel', fn (Context $c) => $this->writer->panelRespond($c->getActor(), $this->seat($c), $this->input($c))),
            $this->post('tapOut', '/{id}/tap-out', fn (Context $c) => $this->controls->tapOut($c->getActor(), $this->seat($c))),
            $this->post('pause', '/{id}/pause', fn (Context $c) => $this->controls->pause($c->getActor(), $this->seat($c), (bool) ($this->input($c)['paused'] ?? false))),
            $this->post('heckles', '/{id}/heckles', fn (Context $c) => $this->controls->heckles($c->getActor(), $this->seat($c), (bool) ($this->input($c)['on'] ?? false))),
            $this->post('removePanelist', '/{id}/remove-panelist', fn (Context $c) => $this->controls->removePanelist($c->getActor(), $this->seat($c), $this->input($c)['userId'] ?? null)),
            $this->post('wall', '/{id}/wall', fn (Context $c) => $this->controls->wall($c->getActor(), $this->seat($c), $this->input($c)['choice'] ?? null)),
            // Not a resource: the moderation log is read-only lines for the host and staff of one Hot Seat.
            Endpoint\Endpoint::make('log')
                ->route('GET', '/{id}/log')
                ->authenticated()
                ->action(fn (Context $c): array => $this->log($c))
                ->response(fn (Context $c, array $rows) => new JsonResponse(['log' => $rows])),
        ];
    }

    /** POST /{id}/<action>: signed in only; answers with the Hot Seat, serialized, after the change. */
    private function post(string $name, string $path, \Closure $action): Endpoint\Endpoint
    {
        $endpoint = Endpoint\Endpoint::make($name)->route('POST', $path)->authenticated()->action(function (Context $c) use ($action) {
            $result = $action($c);
            // What the response includes, in one query each. The panel again through its visibility scope: the
            // writers loaded every row.
            if ($result instanceof Seat) {
                $result->loadMissing(['guest.groups', 'host.groups', 'awards.user.groups']);
                $result->load(['panelists' => fn (HasMany $q) => $q->whereVisibleTo($c->getActor()), 'panelists.user.groups']);
            }

            return $result;
        });

        return $endpoint->defaultInclude(['guest', 'host', 'panelists', 'panelists.user', 'awards', 'awards.user']);
    }

    private function seat(Context $context): Seat
    {
        $seat = $context->model;
        if (! $seat instanceof Seat) {
            throw new PermissionDeniedException();
        }
        $seat->loadMissing(['panelists', 'guest', 'host']);

        return $seat;
    }

    /** @return list<array{action: string, user: string|null, remarkId: int|null, at: string}> */
    private function log(Context $context): array
    {
        $seat = $this->seat($context);
        if (! $this->gate->runs($context->getActor(), $seat)) {
            throw new PermissionDeniedException();
        }

        return array_values(LogEntry::query()->where('event_id', $seat->id)->with('user')->orderByDesc('id')->limit(100)->get()
            ->map(fn (LogEntry $e): array => ['action' => $e->action, 'user' => $e->user?->display_name, 'remarkId' => $e->remark_id, 'at' => $e->created_at->toIso8601String()])
            ->all());
    }

    /** @param Context $context */
    public function creating(object $model, BaseContext $context): ?object
    {
        $this->panels[$model] = $this->writer->prepare($context->getActor(), $model, $this->panelInput[$model] ?? null);

        return $model;
    }

    /** @param Context $context */
    public function created(object $model, BaseContext $context): ?object
    {
        $this->writer->started($context->getActor(), $model, $this->panels[$model] ?? []);

        return $model;
    }

    /** @return list<SortColumn> */
    public function sorts(): array
    {
        return [
            SortColumn::make('heat'),
            SortColumn::make('startsAt'),
            SortColumn::make('liveEndsAt'),
        ];
    }
}
