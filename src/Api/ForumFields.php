<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use ErnestDefoe\HotSeat\Access\Rules;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;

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
                ->get(fn (object $forum, Context $c): bool => ! $this->rules->killed() && ($c->getActor()->hasPermission('ernestdefoe-hot-seat.view') || $c->getActor()->hasPermission('ernestdefoe-hot-seat.moderate'))),
            Schema\Boolean::make('hotSeatCanHost')
                ->get(fn (object $forum, Context $c): bool => ! $this->rules->killed() && $c->getActor()->hasPermission('ernestdefoe-hot-seat.host')),
            Schema\Arr::make('hotSeatRules')
                ->get(fn (): array => [
                    'text' => $this->text(),
                    'heckleMax' => Rules::HECKLE_MAX,
                    'setMax' => Rules::SET_MAX,
                    'nogoMax' => Rules::NOGO_MAX,
                    'panelMin' => Rules::PANEL_MIN,
                    'panelMax' => Rules::PANEL_MAX,
                    'lengths' => Rules::LENGTHS,
                    ...$this->rules->all(),
                ]),
        ];
    }

    private function text(): string
    {
        $text = $this->settings->get('ernestdefoe-hot-seat.rules_text');

        return is_string($text) ? $text : '';
    }
}
