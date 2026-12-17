<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Notification;

use ErnestDefoe\HotSeat\Seat;
use Flarum\Database\AbstractModel;
use Flarum\Http\UrlGenerator;
use Flarum\Locale\TranslatorInterface;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\Notification\MailableInterface;
use Flarum\User\User;

/**
 * A private invitation: to be the guest of honor, or to join the panel. Alert and email; never a public post.
 */
class InviteBlueprint implements AlertableInterface, BlueprintInterface, MailableInterface
{
    /** @param 'seat'|'panel' $role */
    public function __construct(public readonly Seat $seat, public readonly ?User $from, public readonly string $role)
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
        return ['role' => $this->role, 'name' => $this->seat->guest->display_name];
    }

    /** Both views, or Flarum throws while sending, in the queue. */
    public function getEmailViews(): array
    {
        return ['text' => 'ernestdefoe-hot-seat::emails.plain.invite', 'html' => 'ernestdefoe-hot-seat::emails.html.invite'];
    }

    public function getEmailSubject(TranslatorInterface $translator): string
    {
        $key = $this->role === 'seat' ? 'ernestdefoe-hot-seat.email.invite.seat_subject' : 'ernestdefoe-hot-seat.email.invite.panel_subject';

        return $translator->trans($key, ['{name}' => $this->seat->guest->display_name]);
    }

    /** The email's text, for both views. */
    public function body(TranslatorInterface $translator, UrlGenerator $url): string
    {
        $key = $this->role === 'seat' ? 'ernestdefoe-hot-seat.email.invite.seat_body' : 'ernestdefoe-hot-seat.email.invite.panel_body';

        return $translator->trans($key, ['{name}' => $this->seat->guest->display_name, '{url}' => $url->to('forum')->route('hot-seat.seat', ['id' => $this->seat->id])]);
    }

    public static function getType(): string
    {
        return 'hotSeatInvite';
    }

    public static function getSubjectModel(): string
    {
        return Seat::class;
    }
}
