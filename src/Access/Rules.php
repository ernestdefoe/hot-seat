<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Access;

use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The admin's numbers, each held inside a safe range: an admin can make Hot Seat stricter, never switch a
 * safeguard off by typing 0. Consent and tap out have no setting at all.
 */
class Rules
{
    public const PREFIX = 'ernestdefoe-hot-seat.';

    /** key => [lowest, highest] */
    private const RANGES = [
        'min_age_days' => [7, 3650],
        'min_posts' => [5, 100000],
        'clean_days' => [30, 3650],
        'guest_cooldown_days' => [14, 3650],
        'decline_cooldown_days' => [30, 3650],
        'heckle_minutes' => [1, 1440],
        'live_cap' => [1, 10],
        'report_threshold' => [2, 50],
    ];

    public const SET_MAX = 1500;
    public const HECKLE_MAX = 280;
    public const NOGO_MAX = 10;
    public const PANEL_MIN = 2;
    public const PANEL_MAX = 6;
    public const PANEL_RUNNING_MAX = 2;
    public const SAME_GUEST_DAYS = 7;
    public const INVITE_DAYS = 7;
    public const LAST_WORD_HOURS = 24;
    public const WALL_ASK_DAYS = 3;
    public const LENGTHS = [24, 48, 72];
    public const NOGO_LENGTH = 120;
    public const LAST_WORD_MAX = 3;
    public const STAFF_NOTICE_MAX = 20;

    public function __construct(private readonly SettingsRepositoryInterface $settings)
    {
    }

    public function int(string $key): int
    {
        [$low, $high] = self::RANGES[$key];
        $value = $this->settings->get(self::PREFIX.$key);

        return max($low, min($high, is_numeric($value) ? (int) $value : $low));
    }

    public function killed(): bool
    {
        return (bool) $this->settings->get(self::PREFIX.'kill_switch');
    }

    /** @return list<string> lower-cased words that hold a heckle for review instead of posting it */
    public function holdWords(): array
    {
        $raw = $this->settings->get(self::PREFIX.'hold_words');
        $raw = is_string($raw) ? $raw : '';

        return array_values(array_filter(array_map(fn (string $w): string => mb_strtolower(trim($w)), explode(',', $raw)), fn (string $w): bool => $w !== ''));
    }

    /** @return array<string, int> every number, for the forum payload */
    public function all(): array
    {
        $out = [];
        foreach (array_keys(self::RANGES) as $key) {
            $out[$key] = $this->int($key);
        }

        return $out;
    }
}
