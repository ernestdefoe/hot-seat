<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;

/** Every refusal is a sentence under `ernestdefoe-hot-seat.api.*` (full keys, so the locale check sees them). */
class Refuse
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /** @param array<string, string|int> $params */
    public function because(string $key, array $params = [], string $field = 'hotSeat'): ValidationException
    {
        return new ValidationException([$field => $this->translator->trans($key, $params)]);
    }
}
