<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\NoGo;
use ErnestDefoe\HotSeat\Seat;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Illuminate\Database\Eloquent\Builder;

/** SeatResource's fields. Everything is read-only: changes go through the named actions. */
trait SeatFields
{
    /** @return list<\Tobyz\JsonApiServer\Schema\Field\Field> */
    public function fields(): array
    {
        return [
            Schema\Str::make('status')->get(fn (Seat $s): string => $s->status->value),
            Schema\DateTime::make('startsAt')->property('starts_at')->writableOnCreate()->requiredOnCreate(),
            Schema\DateTime::make('liveEndsAt')->property('live_ends_at'),
            Schema\DateTime::make('lastWordEndsAt')->property('last_word_ends_at'),
            Schema\Integer::make('lengthHours')->property('length_hours')->writableOnCreate()->requiredOnCreate(),
            // Write-only: the panel's member ids when starting, checked by SeatWriter::prepare().
            Schema\Arr::make('panelUserIds')->visible(false)->writableOnCreate()->requiredOnCreate()
                ->set(function (Seat $s, mixed $value): void {
                    $this->panelInput[$s] = $value;
                }),
            Schema\Boolean::make('hecklesEnabled')->property('heckles_enabled'),
            Schema\Boolean::make('onWall')->property('on_wall'),
            Schema\Integer::make('heat'),
            Schema\Boolean::make('paused')->get(fn (Seat $s): bool => $s->isPaused()),
            Schema\DateTime::make('endedAt')->property('ended_at'),
            Schema\DateTime::make('createdAt')->property('created_at'),
            // The guest of honor's no-go list: on a single Hot Seat, where it is shown above every composer.
            Schema\Arr::make('nogos')
                ->visible(fn (Seat $s, Context $c): bool => ! $c->listing())
                ->get(fn (Seat $s): array => $s->nogos->map(fn (NoGo $n): string => $n->text)->values()->all()),
            Schema\Arr::make('viewer')
                ->visible(fn (Seat $s, Context $c): bool => ! $c->listing())
                ->get(fn (Seat $s, Context $c): array => $this->viewer->of($c->getActor(), $s)),
            Schema\Relationship\ToOne::make('guest')->type('users')->includable()->writableOnCreate()->requiredOnCreate(),
            Schema\Relationship\ToOne::make('host')->type('users')->includable(),
            Schema\Relationship\ToMany::make('panelists')->type('hot-seat-panelists')->includable()
                ->scope(fn (Builder $query, Context $c) => $query->whereVisibleTo($c->getActor())),
            Schema\Relationship\ToMany::make('awards')->type('hot-seat-awards')->includable(),
        ];
    }
}
