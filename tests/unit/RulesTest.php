<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\unit;

use ErnestDefoe\HotSeat\Access\Rules;
use Flarum\Settings\OverrideSettingsRepository;
use Flarum\Settings\UninstalledSettingsRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** An admin can make Hot Seat stricter, never switch a safeguard off by typing a small number. */
class RulesTest extends TestCase
{
    /** @param array<string, string> $settings */
    private function rules(array $settings): Rules
    {
        return new Rules(new OverrideSettingsRepository(new UninstalledSettingsRepository(), $settings));
    }

    #[Test]
    public function numbers_below_the_floor_are_raised_to_it(): void
    {
        $rules = $this->rules(['ernestdefoe-hot-seat.min_age_days' => '0', 'ernestdefoe-hot-seat.min_posts' => '-3', 'ernestdefoe-hot-seat.report_threshold' => '1', 'ernestdefoe-hot-seat.heckle_minutes' => 'abc']);

        $this->assertSame(7, $rules->int('min_age_days'));
        $this->assertSame(5, $rules->int('min_posts'));
        $this->assertSame(2, $rules->int('report_threshold'));
        $this->assertSame(1, $rules->int('heckle_minutes'));
    }

    #[Test]
    public function stricter_numbers_are_kept_and_caps_have_a_ceiling(): void
    {
        $rules = $this->rules(['ernestdefoe-hot-seat.min_age_days' => '90', 'ernestdefoe-hot-seat.live_cap' => '500']);

        $this->assertSame(90, $rules->int('min_age_days'));
        $this->assertSame(10, $rules->int('live_cap'));
    }

    #[Test]
    public function hold_words_are_trimmed_lower_case_and_never_empty(): void
    {
        $this->assertSame(['dumb', 'ugly'], $this->rules(['ernestdefoe-hot-seat.hold_words' => ' Dumb, ,UGLY ,'])->holdWords());
        $this->assertSame([], $this->rules([])->holdWords());
    }
}
