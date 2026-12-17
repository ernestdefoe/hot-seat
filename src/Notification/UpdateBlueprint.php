<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Notification;

use ErnestDefoe\HotSeat\Seat;
use Flarum\Database\AbstractModel;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\User\User;

/**
 * Everything else a participant hears, one alert each: declined, expired, live, cancelled, ended, closed,
 * set_held, approved, sent_back, wall_ask. The remark id keeps two sets' alerts apart (the syncer matches
 * on data).
 */
class UpdateBlueprint implements AlertableInterface, BlueprintInterface
{
    public function __construct(public readonly Seat $seat, public readonly ?User $from, public readonly string $what, public readonly ?int $remarkId = null)
    {
    }

    public function getSubject(): ?AbstractModel
    {
        return $this->seat;
    }

    public function getFromUser(): ?User
    {
        return $this->from;
    }

    public function getData(): mixed
    {
        // The guest of honor's name rides along: the notification list doesn't include the subject's relations.
        return ['what' => $this->what, 'remark' => $this->remarkId, 'name' => $this->seat->guest->display_name];
    }

    public static function getType(): string
    {
        return 'hotSeatUpdate';
    }

    public static function getSubjectModel(): string
    {
        return Seat::class;
    }
}
