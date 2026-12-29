<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Tests\integration\HotSeatTestCase;
use Flarum\Api\Client;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Guest;
use PHPUnit\Framework\Attributes\Test;

/** Each safeguard, tried through the API the way someone would try to get round it. */
class SafeguardsTest extends HotSeatTestCase
{
    #[Test]
    public function the_guest_of_honor_must_opt_in_and_a_no_keeps_the_host_away(): void
    {
        $id = $this->start();
        // Saying yes needs the explicit "I want this" tick.
        $this->assertSame(422, $this->post(3, "/api/hot-seats/$id/respond", ['accept' => true])->getStatusCode());
        // Nobody else can answer for them.
        $this->assertSame(403, $this->post(2, "/api/hot-seats/$id/respond", ['accept' => true, 'agree' => true])->getStatusCode());
        $this->assertSame(200, $this->post(3, "/api/hot-seats/$id/respond", ['accept' => false])->getStatusCode());
        $this->assertSame('declined', $this->seat($id)->status->value);

        // The same host can't ask again for 30 days, and the refusal never says why.
        $again = $this->startRequest(3, [4, 5], 2);
        $this->assertSame(422, $again->getStatusCode());
        // A refused start frees its lock at once: the next valid start isn't told "busy".
        $this->assertSame(201, $this->startRequest(10, [4, 5], 2)->getStatusCode());
        // The forum's own sentence, whether or not flarum/testing loads this extension's texts.
        $sentence = $this->app()->getContainer()->make(TranslatorInterface::class)->trans('ernestdefoe-hot-seat.api.unavailable', ['{name}' => 'mia']);
        $this->assertSame($sentence, json_decode((string) $again->getBody(), true)['errors'][0]['detail']);
    }

    #[Test]
    public function never_invite_me_and_new_members_are_out_of_reach(): void
    {
        foreach ([9, 8] as $who) {
            $r = $this->startRequest($who, [4, 5], 2);
            $this->assertSame(422, $r->getStatusCode(), "guest $who");
            $r = $this->startRequest(3, [4, $who], 2);
            $this->assertSame(422, $r->getStatusCode(), "panelist $who");
        }
        // The picker never offers them either.
        $names = array_column($this->json($this->get(2, '/api/hot-seats/candidates?filter[q]=ne'))['users'], 'username');
        $this->assertNotContains('newbie', $names);
        $names = array_column($this->json($this->get(2, '/api/hot-seats/candidates?filter[q]=pr'))['users'], 'username');
        $this->assertNotContains('private', $names);
        $this->assertContains('mia', array_column($this->json($this->get(2, '/api/hot-seats/candidates?filter[q]=mi'))['users'], 'username'));
        // Case doesn't matter on any database (PostgreSQL's LIKE is case-sensitive; this uses ILIKE there).
        $this->assertContains('mia', array_column($this->json($this->get(2, '/api/hot-seats/candidates?filter[q]=MI'))['users'], 'username'));
        // A typed wildcard is dropped, never matched.
        $this->assertSame([], $this->json($this->get(2, '/api/hot-seats/candidates?filter[q]=%25%25'))['users']);

        // And a new member can't heckle or report.
        $id = $this->live();
        $this->assertSame(422, $this->remark(8, $id, 'heckle', 'Hi')->getStatusCode());
        $heckle = $this->json($this->remark(7, $id, 'heckle', 'Fine one'));
        $this->assertSame(422, $this->post(8, "/api/hot-seat-remarks/{$heckle['data']['id']}/report")->getStatusCode());
        // Nor move heat or the awards with Burns.
        $this->assertSame(422, $this->post(8, "/api/hot-seat-remarks/{$heckle['data']['id']}/burn", ['on' => true])->getStatusCode());
        $this->assertSame(0, $this->seat($id)->heat);
    }

    #[Test]
    public function only_hosts_start_and_signed_out_visitors_write_nothing(): void
    {
        $r = $this->startRequest(3, [4, 5], 10);
        $this->assertSame(403, $r->getStatusCode());

        $id = $this->live();
        $client = $this->app()->getContainer()->make(Client::class)->withActor(new Guest())->withErrorHandling();
        $remark = ['data' => ['type' => 'hot-seat-remarks', 'attributes' => ['kind' => 'heckle', 'content' => 'x'], 'relationships' => ['seat' => ['data' => ['type' => 'hot-seats', 'id' => (string) $id]]]]];
        // Refused either way: 404 because a signed-out visitor can't see the Hot Seat it names.
        $this->assertContains($client->withBody($remark)->send('POST', '/hot-seat-remarks')->getStatusCode(), [401, 404]);
        $this->assertContains($client->withBody([])->send('POST', "/hot-seats/$id/tap-out")->getStatusCode(), [401, 404]);
        $this->assertSame(0, $this->database()->table('hot_seat_remarks')->count());
    }

    #[Test]
    public function tapping_out_ends_it_at_once_and_hides_everything_said(): void
    {
        $id = $this->live();
        $this->remark(7, $id, 'heckle', 'Heckle before the tap out');
        // A panelist can't end it for the guest of honor.
        $this->assertSame(403, $this->post(4, "/api/hot-seats/$id/tap-out")->getStatusCode());
        $this->assertSame(200, $this->post(3, "/api/hot-seats/$id/tap-out")->getStatusCode());

        $this->assertSame('tapped_out', $this->seat($id)->status->value);
        $this->assertSame(404, $this->get(10, "/api/hot-seats/$id")->getStatusCode());
        $this->assertSame([], $this->contents(7, $id));
        $this->assertSame([], $this->contents(4, $id));
        $this->assertSame(['Heckle before the tap out'], $this->contents(3, $id));
        $this->assertSame(['Heckle before the tap out'], $this->contents(1, $id));
        // Over means over: nothing can be posted, and no awards when its time would have come.
        // The heckler can't even see it now.
        $this->assertSame(404, $this->remark(7, $id, 'heckle', 'After')->getStatusCode());
        $this->travel(60);
        $this->assertSame(0, $this->database()->table('hot_seat_awards')->count());
        // And it never counts against the guest of honor. (A new panel: 4 and 5 roasted them this week.)
        $this->assertSame(201, $this->startRequest(3, [6, 10], 2)->getStatusCode());
    }

    #[Test]
    public function heckles_have_a_cool_down_and_the_guest_of_honor_a_wait_between_hot_seats(): void
    {
        $id = $this->live();
        $this->assertSame(201, $this->remark(7, $id, 'heckle', 'One')->getStatusCode());
        $this->assertSame(422, $this->remark(7, $id, 'heckle', 'Two')->getStatusCode());
        Carbon::setTestNow(Carbon::now()->addMinutes(3));
        $this->assertSame(201, $this->remark(7, $id, 'heckle', 'Two')->getStatusCode());

        $this->travel(60);
        $this->assertSame('closed', $this->seat($id)->status->value);
        // Inside 60 days: no new Hot Seat for the same member, from any host.
        $this->assertSame(422, $this->startRequest(3, [5, 6], 1)->getStatusCode());
    }

    #[Test]
    public function panel_sets_wait_for_the_host_or_staff_and_go_one_per_panelist(): void
    {
        $id = $this->live();
        $this->assertSame(422, $this->remark(6, $id, 'set', 'Not on the panel (never accepted)')->getStatusCode());
        $set = $this->json($this->remark(4, $id, 'set', 'Set one'));
        $this->assertSame(422, $this->remark(4, $id, 'set', 'Set two')->getStatusCode());
        // Panelists and the crowd can't approve; staff can, even when not the host.
        // A held set is invisible to the other panelists, so there is nothing for them to approve.
        $this->assertSame(404, $this->post(5, "/api/hot-seat-remarks/{$set['data']['id']}/review", ['approve' => true])->getStatusCode());
        $this->assertSame([], $this->contents(5, $id));
        $this->assertSame(200, $this->post(1, "/api/hot-seat-remarks/{$set['data']['id']}/review", ['approve' => true])->getStatusCode());
        // Once approved, it can't be approved again or edited into something the host never saw.
        $this->assertSame(403, $this->post(2, "/api/hot-seat-remarks/{$set['data']['id']}/review", ['approve' => false])->getStatusCode());
        $this->assertSame(403, $this->post(4, "/api/hot-seat-remarks/{$set['data']['id']}/edit", ['content' => 'Swapped'])->getStatusCode());
        $this->assertSame(['Set one'], $this->contents(10, $id));
    }

    #[Test]
    public function reports_hide_a_heckle_and_the_guest_of_honor_can_hide_anything(): void
    {
        $id = $this->live();
        $a = $this->json($this->remark(7, $id, 'heckle', 'Crosses a line'))['data']['id'];
        $b = $this->json($this->remark(10, $id, 'heckle', 'Guest hides this'))['data']['id'];

        $this->post(10, "/api/hot-seat-remarks/$a/report");
        $this->post(10, "/api/hot-seat-remarks/$a/report");
        $this->assertContains('Crosses a line', $this->contents(4, $id));
        $this->post(4, "/api/hot-seat-remarks/$a/report");
        $this->post(5, "/api/hot-seat-remarks/$a/report");
        $this->assertNotContains('Crosses a line', $this->contents(4, $id));
        $this->assertContains('Crosses a line', $this->contents(7, $id));

        $this->assertSame(403, $this->post(7, "/api/hot-seat-remarks/$b/hide")->getStatusCode());
        $this->assertSame(200, $this->post(3, "/api/hot-seat-remarks/$b/hide")->getStatusCode());
        $this->assertNotContains('Guest hides this', $this->contents(7, $id));
        $this->assertContains('Guest hides this', $this->contents(10, $id));
        // The guest of honor sees what they hid (to undo it), never what reports or staff hid.
        $this->assertContains('Guest hides this', $this->contents(3, $id));
        $this->assertNotContains('Crosses a line', $this->contents(3, $id));
    }

    #[Test]
    public function staff_pause_and_the_kill_switch_stop_everything(): void
    {
        $id = $this->live();
        $this->assertSame(403, $this->post(7, "/api/hot-seats/$id/pause", ['paused' => true])->getStatusCode());
        $this->assertSame(200, $this->post(2, "/api/hot-seats/$id/pause", ['paused' => true])->getStatusCode());
        $this->assertSame(422, $this->remark(7, $id, 'heckle', 'Paused')->getStatusCode());
        $this->post(2, "/api/hot-seats/$id/pause", ['paused' => false]);
        $this->assertSame(201, $this->remark(7, $id, 'heckle', 'Resumed')->getStatusCode());

        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('ernestdefoe-hot-seat.kill_switch', '1');
        $this->assertSame([], $this->json($this->get(10, '/api/hot-seats'))['data']);
        $this->assertSame(1, count($this->json($this->get(1, '/api/hot-seats'))['data']));
        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        // Members can't see it; staff can, but can't post either.
        $this->assertSame(404, $this->remark(7, $id, 'heckle', 'Killed')->getStatusCode());
        $this->assertSame(422, $this->remark(1, $id, 'heckle', 'Killed')->getStatusCode());
        $this->assertSame(403, $this->startRequest(10, [5, 6], 1)->getStatusCode());
    }
}
