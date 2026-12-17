<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Access\Rules;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;

/** What the forum payload carries for us: settings are loaded already and the actor's groups too, so no query. */
class ForumFields
{
    public function __construct(private readonly Rules $rules, private readonly SettingsRepositoryInterface $settings)
    {
    }

    /** @return list<Schema\Attribute> */
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('hotSeatCanView')
                ->get(fn (object $forum, Context $c): bool => $this->canView($c->getActor())),
            Schema\Boolean::make('hotSeatCanHost')
                ->get(fn (object $forum, Context $c): bool => ! $this->rules->killed() && $c->getActor()->hasPermission('ernestdefoe-hot-seat.host')),
            // Every signed-in member: an invitation can reach someone without the view permission, or while the
            // forum is paused. Nothing in it is private.
            Schema\Arr::make('hotSeatRules')
                ->visible(fn (object $forum, Context $c): bool => ! $c->getActor()->isGuest())
                ->get(fn (): array => [
                    'text' => $this->text(),
                    'heckleMax' => Rules::HECKLE_MAX,
                    'setMax' => Rules::SET_MAX,
                    'nogoMax' => Rules::NOGO_MAX,
                    'nogoLength' => Rules::NOGO_LENGTH,
                    'panelMin' => Rules::PANEL_MIN,
                    'panelMax' => Rules::PANEL_MAX,
                    'lengths' => Rules::LENGTHS,
                    ...$this->rules->all(),
                ]),
        ];
    }

    private function canView(User $actor): bool
    {
        return ! $this->rules->killed() && ($actor->hasPermission('ernestdefoe-hot-seat.view') || $actor->hasPermission('ernestdefoe-hot-seat.moderate'));
    }

    private function text(): string
    {
        $text = $this->settings->get('ernestdefoe-hot-seat.rules_text');

        return is_string($text) ? $text : '';
    }
}
