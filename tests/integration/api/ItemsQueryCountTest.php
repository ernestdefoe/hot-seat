<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\FlarumDevKit\AssertsQueryCount;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/** The items list costs the same number of queries for 1 item or 20, each by its own author. */
class ItemsQueryCountTest extends TestCase
{
    use AssertsQueryCount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-hot-seat');
    }

    #[Test]
    public function listing_items_does_not_query_per_item(): void
    {
        $counts = $this->assertQueryCountStable(
            seed: function (int $count, int $existing): void {
                for ($i = $existing + 1; $i <= $count; $i++) {
                    $userId = 100 + $i;
                    $this->database()->table('users')->insert(['id' => $userId, 'username' => "author$i", 'email' => "author$i@machine.local", 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::now()]);
                    $this->database()->table('hot_seat_items')->insert(['user_id' => $userId, 'title' => "Item $i", 'created_at' => Carbon::now()]);
                }
            },
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/hot-seat-items', ['authenticatedAs' => $actor]),
        );

        $this->assertSame(['guest', 'user 1'], array_keys($counts));
    }
}
