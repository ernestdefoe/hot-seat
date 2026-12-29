<?php

declare(strict_types=1);

/*
 * Hot Seat for Flarum 2: opt-in roast events.
 *
 * A host invites a guest of honor and a panel (SeatWriter); nothing is public until the guest of honor says
 * yes. Panel sets wait for the host or staff, the crowd heckles, the guest of honor has the last word, and
 * the scheduler (hot-seat:tick → Clock) opens and closes each one on time. Everything said lives in our own
 * tables behind allow-list visibility scopes (Access\Scope*), so no other extension, search index or email
 * ever sees a held, hidden or tapped-out remark.
 *
 * String literals only below, never one of our class constants read at load time: it would autoload during
 * boot and fatal every request while a deploy swaps composer's autoload map.
 */

use ErnestDefoe\HotSeat\Access;
use ErnestDefoe\HotSeat\Api;
use ErnestDefoe\HotSeat\Console\TickCommand;
use ErnestDefoe\HotSeat\Content;
use ErnestDefoe\HotSeat\HotSeatServiceProvider;
use ErnestDefoe\HotSeat\Notification;
use ErnestDefoe\HotSeat\Panelist;
use ErnestDefoe\HotSeat\Pictures;
use ErnestDefoe\HotSeat\Remark;
use ErnestDefoe\HotSeat\Search;
use ErnestDefoe\HotSeat\Seat;
use Flarum\Api\Resource\ForumResource;
use Flarum\Extend;
use Flarum\Search\Database\DatabaseSearchDriver;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        // The pages and the host's form are lazy chunks in here, fetched when first opened.
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/hot-seat', 'hot-seat.grill', Content\Grill::class)
        ->route('/hot-seat/{id:\d+}', 'hot-seat.seat', Content\SeatTitle::class),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\View())
        ->namespace('ernestdefoe-hot-seat', __DIR__.'/views'),

    (new Extend\ServiceProvider())
        ->register(HotSeatServiceProvider::class),

    new Extend\ApiResource(Api\SeatResource::class),
    new Extend\ApiResource(Api\RemarkResource::class),
    new Extend\ApiResource(Api\PanelistResource::class),
    new Extend\ApiResource(Api\AwardResource::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(Api\ForumFields::class),

    (new Extend\ModelVisibility(Seat::class))
        ->scope(Access\ScopeSeatVisibility::class),
    (new Extend\ModelVisibility(Remark::class))
        ->scope(Access\ScopeRemarkVisibility::class),
    (new Extend\ModelVisibility(Panelist::class))
        ->scope(Access\ScopePanelistVisibility::class),

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addSearcher(Seat::class, Search\SeatSearcher::class)
        ->addFilter(Search\SeatSearcher::class, Search\TabFilter::class)
        ->addSearcher(Remark::class, Search\RemarkSearcher::class)
        ->addFilter(Search\RemarkSearcher::class, Search\SeatFilter::class),

    // "Never invite me to a Hot Seat", on the member's settings page; read on the server by Eligibility.
    (new Extend\User())
        ->registerPreference('hotSeatNever', 'boolval', false),

    // Both subjects are Hot Seats, which have SeatResource.
    (new Extend\Notification()) // standards-ok: the subject, Seat, has SeatResource
        ->type(Notification\InviteBlueprint::class, ['alert', 'email'])
        ->type(Notification\UpdateBlueprint::class, ['alert']),

    (new Extend\Console())
        ->command(TickCommand::class)
        ->schedule(TickCommand::class, function (ScheduledEvent $event): void {
            $event->everyMinute()->withoutOverlapping();
        }),

    (new Extend\Settings())
        ->default('ernestdefoe-hot-seat.min_age_days', 30)
        ->default('ernestdefoe-hot-seat.min_posts', 25)
        ->default('ernestdefoe-hot-seat.clean_days', 90)
        ->default('ernestdefoe-hot-seat.guest_cooldown_days', 60)
        ->default('ernestdefoe-hot-seat.decline_cooldown_days', 30)
        ->default('ernestdefoe-hot-seat.heckle_minutes', 2)
        ->default('ernestdefoe-hot-seat.live_cap', 2)
        ->default('ernestdefoe-hot-seat.report_threshold', 3)
        ->default('ernestdefoe-hot-seat.kill_switch', false)
        ->default('ernestdefoe-hot-seat.rules_text', '')
        ->default('ernestdefoe-hot-seat.hold_words', ''),

    (new Extend\Conditional())
        // Members' pictures follow the Gravatar extension's settings.
        ->whenExtensionEnabled('ianm-gravatar', fn () => [new Pictures()]),
];
