<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat;

use Carbon\Carbon;
use DateTimeInterface;

/** Typed reads of loosely typed values: id lists from pluck(), booleans from a request, times from max(). */
final class Ids
{
    /**
     * @param iterable<mixed> $values
     * @return list<int>
     */
    public static function list(iterable $values): array
    {
        $out = [];
        foreach ($values as $value) {
            if (is_numeric($value)) {
                $out[] = (int) $value;
            }
        }

        return $out;
    }

    public static function flag(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function time(mixed $value): ?Carbon
    {
        return $value instanceof DateTimeInterface || (is_string($value) && $value !== '') ? Carbon::parse($value) : null;
    }
}
