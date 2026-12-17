<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\integration;

use Carbon\Carbon;
use ErnestDefoe\HotSeat\Clock;
use ErnestDefoe\HotSeat\Seat;
use Flarum\Testing\integration\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Members: 1 admin, 2 host (Moderators), 3 guest of honor, 4-6 panel, 7 heckler, 8 brand-new member,
 * 9 "never invite me", 10 bystander. All but 8 pass the trust bar.
 */
abstract class HotSeatTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00'));
        $this->extension('ernestdefoe-hot-seat');

        $old = Carbon::parse('2025-01-01');
        $users = [];
        foreach ([2 => 'host', 3 => 'mia', 4 => 'devon', 5 => 'sam', 6 => 'lu', 7 => 'ari', 8 => 'newbie', 9 => 'private', 10 => 'bea'] as $id => $name) {
            $users[] = [
                'id' => $id, 'username' => $name, 'email' => "$name@machine.local", 'is_email_confirmed' => 1, 'password' => 'x',
                'joined_at' => $id === 8 ? Carbon::parse('2026-11-30') : $old, 'comment_count' => $id === 8 ? 0 : 50,
                'preferences' => $id === 9 ? json_encode(['hotSeatNever' => true]) : null,
            ];
        }
        $this->prepareDatabase(['users' => $users, 'group_user' => [['user_id' => 2, 'group_id' => 4]]]);
    }

    /**
     * Tests run the queue in the request (sync): Flarum's email driver queues one job per recipient and each
     * job loads its member again. On a real queue that happens in the worker, not the request.
     *
     * @return list<string>
     */
    protected function allowedRepeatedQueries(): array
    {
        return ['select * from "users" where "users"."id" = ? limit 1'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $attributes */
    protected function post(int $as, string $path, array $attributes = []): ResponseInterface
    {
        return $this->send($this->request('POST', $path, ['authenticatedAs' => $as, 'json' => ['data' => ['attributes' => $attributes]]]));
    }

    /** flarum/testing doesn't read a query string from the path: it is parsed here. */
    protected function get(?int $as, string $path): ResponseInterface
    {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
        $request = $this->request('GET', $path, $as !== null ? ['authenticatedAs' => $as] : []);

        return $this->send($request->withQueryParams($query));
    }

    /** @return array<string, mixed> */
    protected function json(ResponseInterface $response): array
    {
        $json = json_decode((string) $response->getBody(), true);

        return is_array($json) ? $json : [];
    }

    /**
     * POST /api/hot-seats as $host: a 24 h Hot Seat two hours from now.
     *
     * @param list<int> $panel
     */
    protected function startRequest(int $guest, array $panel, int $host = 2): ResponseInterface
    {
        return $this->send($this->request('POST', '/api/hot-seats', ['authenticatedAs' => $host, 'json' => ['data' => [
            'type' => 'hot-seats',
            'attributes' => ['panelUserIds' => $panel, 'lengthHours' => 24, 'startsAt' => Carbon::now()->addHours(2)->toIso8601String()],
            'relationships' => ['guest' => ['data' => ['type' => 'users', 'id' => (string) $guest]]],
        ]]]));
    }

    /**
     * Host 2 starts a 24 h Hot Seat for member 3 with panel 4, 5, 6, two hours from now.
     *
     * @param list<int> $panel
     */
    protected function start(int $guest = 3, array $panel = [4, 5, 6], int $host = 2): int
    {
        $response = $this->startRequest($guest, $panel, $host);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        return (int) $this->json($response)['data']['id'];
    }

    /** start(), the guest of honor's yes, panel 4 and 5 accept, and the clock moves it live. */
    protected function live(string $wall = 'yes'): int
    {
        $id = $this->start();
        $this->assertSame(200, $this->post(3, "/api/hot-seats/$id/respond", ['accept' => true, 'agree' => true, 'nogos' => ['My job'], 'wallChoice' => $wall])->getStatusCode());
        $this->assertSame(200, $this->post(4, "/api/hot-seats/$id/panel", ['accept' => true, 'agree' => true])->getStatusCode());
        $this->assertSame(200, $this->post(5, "/api/hot-seats/$id/panel", ['accept' => true, 'agree' => true])->getStatusCode());
        $this->travel(3);
        $this->assertSame('live', $this->seat($id)->status->value);

        return $id;
    }

    /** Moves the clock forward and runs every due step, as the scheduler would. */
    protected function travel(int $hours): void
    {
        Carbon::setTestNow(Carbon::now()->addHours($hours));
        $clock = $this->app()->getContainer()->make(Clock::class);
        foreach (Seat::query()->get() as $seat) {
            $clock->advance($seat);
        }
    }

    protected function seat(int $id): Seat
    {
        return Seat::query()->findOrFail($id);
    }

    protected function remark(int $as, int $seat, string $kind, string $content): ResponseInterface
    {
        return $this->send($this->request('POST', '/api/hot-seat-remarks', ['authenticatedAs' => $as, 'json' => ['data' => [
            'type' => 'hot-seat-remarks',
            'attributes' => ['kind' => $kind, 'content' => $content],
            'relationships' => ['seat' => ['data' => ['type' => 'hot-seats', 'id' => (string) $seat]]],
        ]]]));
    }

    /** @return list<string> contents of the remarks $as can list in Hot Seat $seat */
    protected function contents(?int $as, int $seat): array
    {
        $body = $this->json($this->get($as, "/api/hot-seat-remarks?filter[seat]=$seat"));

        return array_map(fn (array $r): string => $r['attributes']['content'], $body['data'] ?? []);
    }
}
