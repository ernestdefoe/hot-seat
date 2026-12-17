<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Api;

use Flarum\Api\Context;
use Illuminate\Support\Arr;

/** The named actions' `data.attributes`, string keys only. */
trait ReadsInput
{
    /** @return array<string, mixed> */
    private function input(Context $context): array
    {
        $attributes = Arr::get($context->body() ?? [], 'data.attributes');

        return is_array($attributes) ? array_filter($attributes, 'is_string', ARRAY_FILTER_USE_KEY) : [];
    }
}
