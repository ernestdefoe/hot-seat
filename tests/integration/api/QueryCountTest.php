<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\FlarumDevKit\AssertsQueryCount;
use ErnestDefoe\HotSeat\Tests\integration\HotSeatTestCase;
use PHPUnit\Framework\Attributes\Test;

/** The Grill and a Hot Seat's remarks cost the same number of queries for 1 row or 20. */
class QueryCountTest extends HotSeatTestCase
{
    use AssertsQueryCount;

    #[Test]
    public function the_grill_does_not_query_per_hot_seat(): void
    {
        $this->assertQueryCountStable(
            seed: function (int $count, int $existing): void {
                for ($i = $existing + 1; $i <= $count; $i++) {
                    $guest = 200 + $i;
                    $this->database()->table('users')->insert(['id' => $guest, 'username' => "g$i", 'email' => "g$i@machine.local", 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::parse('2025-01-01'), 'comment_count' => 50]);
                    $id = $this->database()->table('hot_seat_events')->insertGetId([
                        'guest_user_id' => $guest, 'host_user_id' => 2, 'status' => 'live', 'length_hours' => 24,
                        'starts_at' => Carbon::now(), 'live_ends_at' => Carbon::now()->addDay(), 'last_word_ends_at' => Carbon::now()->addDays(2),
                        'created_at' => Carbon::now(),
                    ]);
                    foreach ([4, 5] as $panelist) {
                        $this->database()->table('hot_seat_panelists')->insert(['event_id' => $id, 'user_id' => $panelist, 'state' => 'accepted']);
                    }
                }
            },
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/hot-seats', ['authenticatedAs' => $actor]),
            actors: [7, 1],
        );
    }

    #[Test]
    public function a_hot_seats_remarks_do_not_query_per_remark(): void
    {
        $seat = $this->database()->table('hot_seat_events')->insertGetId([
            'guest_user_id' => 3, 'host_user_id' => 2, 'status' => 'live', 'length_hours' => 24,
            'starts_at' => Carbon::now(), 'live_ends_at' => Carbon::now()->addDay(), 'last_word_ends_at' => Carbon::now()->addDays(2),
            'created_at' => Carbon::now(),
        ]);
        $this->assertQueryCountStable(
            seed: function (int $count, int $existing) use ($seat): void {
                for ($i = $existing + 1; $i <= $count; $i++) {
                    $author = 300 + $i;
                    $this->database()->table('users')->insert(['id' => $author, 'username' => "h$i", 'email' => "h$i@machine.local", 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => Carbon::parse('2025-01-01'), 'comment_count' => 50]);
                    $this->database()->table('hot_seat_remarks')->insert(['event_id' => $seat, 'user_id' => $author, 'kind' => 'heckle', 'content' => "Heckle $i", 'status' => 'visible', 'created_at' => Carbon::now()]);
                }
            },
            makeRequest: function (?int $actor) use ($seat) {
                return $this->request('GET', '/api/hot-seat-remarks', ['authenticatedAs' => $actor])->withQueryParams(['filter' => ['seat' => (string) $seat]]);
            },
            actors: [7, 1, 3],
        );
    }
}
