<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Content;

use Flarum\Frontend\Document;
use Flarum\Locale\TranslatorInterface;
use Psr\Http\Message\ServerRequestInterface;

/** The Grill's page title in the HTML the server sends, for shared links and search engines. */
class Grill
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function __invoke(Document $document, ServerRequestInterface $request): void
    {
        $document->title = $this->translator->trans('ernestdefoe-hot-seat.forum.grill.title');
    }
}
