<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\unit;

use ErnestDefoe\HotSeat\Ids;
use ErnestDefoe\HotSeat\Status;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class StatusTest extends TestCase
{
    #[Test]
    public function only_live_and_last_word_are_public_and_a_tap_out_is_over(): void
    {
        $this->assertSame(['live', 'last_word'], Status::onStage());
        $this->assertSame(['invited', 'panel', 'live', 'last_word'], Status::active());
        $this->assertTrue(Status::TappedOut->over());
        $this->assertFalse(Status::LastWord->over());
    }

    #[Test]
    public function loose_values_are_read_strictly(): void
    {
        $this->assertSame([1, 2], Ids::list(['1', 2, 'x', null]));
        $this->assertTrue(Ids::flag('true'));
        $this->assertFalse(Ids::flag('no'));
        $this->assertNull(Ids::time(''));
    }
}
