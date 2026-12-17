<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\integration\api;

use ErnestDefoe\HotSeat\Tests\integration\HotSeatTestCase;
use PHPUnit\Framework\Attributes\Test;

/** A Hot Seat from the host's invitation to the Ember Wall. */
class FlowTest extends HotSeatTestCase
{
    #[Test]
    public function a_hot_seat_runs_from_invitation_to_the_ember_wall(): void
    {
        $id = $this->start();
        // Nothing is public until the guest of honor says yes: not the bystander, not even the panel.
        $this->assertSame(404, $this->get(10, "/api/hot-seats/$id")->getStatusCode());
        $this->assertSame(404, $this->get(4, "/api/hot-seats/$id")->getStatusCode());
        $this->assertSame(200, $this->get(3, "/api/hot-seats/$id")->getStatusCode());

        $this->assertSame(200, $this->post(3, "/api/hot-seats/$id/respond", ['accept' => true, 'agree' => true, 'nogos' => ['My job', 'The 2019 meetup'], 'wallChoice' => 'yes'])->getStatusCode());
        $this->assertSame(200, $this->get(4, "/api/hot-seats/$id")->getStatusCode());
        $this->assertSame(1, $this->database()->table('notifications')->where('user_id', 4)->where('type', 'hotSeatInvite')->count());
        $this->assertSame(404, $this->get(10, "/api/hot-seats/$id")->getStatusCode());

        $this->post(4, "/api/hot-seats/$id/panel", ['accept' => true, 'agree' => true]);
        $this->post(5, "/api/hot-seats/$id/panel", ['accept' => true, 'agree' => true]);
        $this->travel(3);
        $show = $this->json($this->get(10, "/api/hot-seats/$id"));
        $this->assertSame('live', $show['data']['attributes']['status']);
        $this->assertSame(['My job', 'The 2019 meetup'], $show['data']['attributes']['nogos']);

        // A set waits for the host; the public sees it only once approved.
        $set = $this->json($this->remark(4, $id, 'set', 'Mia has posted "quick question" 412 times.'));
        $this->assertSame('held', $set['data']['attributes']['status']);
        $this->assertSame([], $this->contents(10, $id));
        $this->assertSame(200, $this->post(2, "/api/hot-seat-remarks/{$set['data']['id']}/review", ['approve' => true])->getStatusCode());
        $this->assertSame(['Mia has posted "quick question" 412 times.'], $this->contents(10, $id));

        $heckle = $this->json($this->remark(7, $id, 'heckle', 'See above.'));
        $this->assertSame('visible', $heckle['data']['attributes']['status']);
        $this->post(10, "/api/hot-seat-remarks/{$set['data']['id']}/burn", ['on' => true]);
        $this->post(7, "/api/hot-seat-remarks/{$set['data']['id']}/burn", ['on' => true]);
        $this->post(10, "/api/hot-seat-remarks/{$heckle['data']['id']}/burn", ['on' => true]);
        $this->assertSame(3, $this->seat($id)->heat);

        // The last word is the guest of honor's alone.
        $this->travel(24);
        $this->assertSame('last_word', $this->seat($id)->status->value);
        $this->assertSame(422, $this->remark(7, $id, 'heckle', 'Too late')->getStatusCode());
        $this->assertSame(422, $this->remark(4, $id, 'last_word', 'Not mine')->getStatusCode());
        $this->assertSame(201, $this->remark(3, $id, 'last_word', 'Thank you all.')->getStatusCode());

        $this->travel(25);
        $seat = $this->seat($id);
        $this->assertSame('closed', $seat->status->value);
        $this->assertTrue($seat->on_wall);
        $awards = $this->database()->table('hot_seat_awards')->where('event_id', $id)->pluck('user_id', 'kind')->all();
        $this->assertEquals(['thick_skin' => 3, 'tongs' => 4, 'best_heckle' => 7], $awards);

        $wall = $this->json($this->get(10, '/api/hot-seats?filter[tab]=wall'));
        $this->assertSame([(string) $id], array_column($wall['data'], 'id'));
        // Heat is frozen once it closes.
        $this->assertSame(422, $this->post(5, "/api/hot-seat-remarks/{$set['data']['id']}/burn", ['on' => true])->getStatusCode());
    }

    #[Test]
    public function without_two_accepted_panelists_it_is_called_off(): void
    {
        $id = $this->start();
        $this->post(3, "/api/hot-seats/$id/respond", ['accept' => true, 'agree' => true]);
        $this->post(4, "/api/hot-seats/$id/panel", ['accept' => true, 'agree' => true]);
        $this->post(5, "/api/hot-seats/$id/panel", ['accept' => false]);
        $this->travel(3);
        $this->assertSame('cancelled', $this->seat($id)->status->value);
        $this->assertSame(404, $this->get(10, "/api/hot-seats/$id")->getStatusCode());
    }

    #[Test]
    public function an_unanswered_invitation_expires(): void
    {
        $id = $this->start();
        $this->travel(3);
        $this->assertSame('expired', $this->seat($id)->status->value);
        $this->assertSame(403, $this->post(3, "/api/hot-seats/$id/respond", ['accept' => true, 'agree' => true])->getStatusCode());
    }
}
