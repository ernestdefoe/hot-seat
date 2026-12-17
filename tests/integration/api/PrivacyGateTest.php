<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\integration\api;

use ErnestDefoe\HotSeat\Tests\integration\HotSeatTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The allow-list holds everywhere, not only on our own endpoints: held, hidden and tapped-out words never
 * show up in any response a signed-out visitor or an uninvolved member can get, core's included.
 */
class PrivacyGateTest extends HotSeatTestCase
{
    #[Test]
    public function held_hidden_and_tapped_out_words_leak_nowhere(): void
    {
        // An invitation nobody has answered yet: its panel and its existence stay private.
        $invited = $this->start(10, [4, 5], 1);

        $live = $this->live();
        $this->remark(4, $live, 'set', 'SECRET-HELD-SET');
        $hidden = $this->json($this->remark(7, $live, 'heckle', 'SECRET-HIDDEN-HECKLE'))['data']['id'];
        $this->post(3, "/api/hot-seat-remarks/$hidden/hide");
        $this->remark(10, $live, 'heckle', 'PUBLIC-HECKLE');

        $responses = [];
        foreach ([null, 6, 8, 10] as $who) {
            foreach (['/api/hot-seats', "/api/hot-seats/$live", "/api/hot-seats/$invited", '/api/hot-seats?filter[tab]=mine',
                "/api/hot-seat-remarks?filter[seat]=$live", '/api/discussions', '/api/posts', '/api/users', '/api', '/', '/hot-seat', "/hot-seat/$live"] as $path) {
                $responses["$path as ".($who ?? 'guest')] = (string) $this->get($who, $path)->getBody();
            }
            if ($who !== null) {
                $responses["notifications as $who"] = (string) $this->get($who, '/api/notifications')->getBody();
            }
        }

        foreach ($responses as $where => $body) {
            foreach (['SECRET-HELD-SET', 'SECRET-HIDDEN-HECKLE'] as $secret) {
                $this->assertStringNotContainsString($secret, $body, "$secret leaked in $where");
            }
        }
        // The invitation to member 10 isn't anyone else's business.
        $this->assertSame(404, $this->get(7, "/api/hot-seats/$invited")->getStatusCode());
        // And the public part really is public to members (proves the sweep looked at a live page).
        $this->assertStringContainsString('PUBLIC-HECKLE', $responses["/api/hot-seat-remarks?filter[seat]=$live as 6"]);
        // Its author still sees the hidden heckle, as if nothing happened: the guest of honor's hide is quiet.
        $own = $this->json($this->get(7, "/api/hot-seat-remarks?filter[seat]=$live"))['data'];
        $mine = array_values(array_filter($own, fn (array $r): bool => $r['id'] === $hidden));
        $this->assertSame('visible', $mine[0]['attributes']['status']);
        $this->assertStringNotContainsString('PUBLIC-HECKLE', $responses["/api/hot-seat-remarks?filter[seat]=$live as guest"]);

        // Tapped out: even the public heckle is gone for everyone but the guest of honor and staff.
        $this->post(3, "/api/hot-seats/$live/tap-out");
        foreach ([null, 4, 7, 10] as $who) {
            $this->assertStringNotContainsString('PUBLIC-HECKLE', (string) $this->get($who, "/api/hot-seat-remarks?filter[seat]=$live")->getBody(), 'as '.($who ?? 'guest'));
        }
        $this->assertStringContainsString('PUBLIC-HECKLE', (string) $this->get(3, "/api/hot-seat-remarks?filter[seat]=$live")->getBody());
    }

    #[Test]
    public function a_pending_panel_is_hidden_from_its_own_members_until_the_guest_of_honor_says_yes(): void
    {
        $id = $this->start();
        $this->assertSame(404, $this->get(4, "/api/hot-seats/$id")->getStatusCode());
        $this->assertSame([], $this->json($this->get(4, '/api/hot-seats?filter[tab]=mine'))['data']);
        // The guest of honor does see who would roast them, before deciding.
        $panel = $this->json($this->get(3, "/api/hot-seats/$id"))['data']['relationships']['panelists']['data'];
        $this->assertCount(3, $panel);
    }
}
