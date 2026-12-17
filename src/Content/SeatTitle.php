<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Content;

use ErnestDefoe\HotSeat\Seat;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;

/** "Mia's Hot Seat" as the page title, only when the visitor may see that Hot Seat: otherwise nothing is said. */
class SeatTitle
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function __invoke(Document $document, ServerRequestInterface $request): void
    {
        $id = Arr::get($request->getQueryParams(), 'id');
        $seat = is_numeric($id) ? Seat::query()->whereVisibleTo(RequestUtil::getActor($request))->with('guest')->find((int) $id) : null;
        if ($seat instanceof Seat && $seat->guest !== null) {
            $document->title = $this->translator->trans('ernestdefoe-hot-seat.forum.seat.title', ['{name}' => $seat->guest->display_name]);
        }
    }
}
