<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\integration\api;

use Flarum\Api\Client;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\Guest;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/** Members: 1 admin, 2 member (the default Members group, which may add items), 3 another member. */
class ItemsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-hot-seat');
        $this->prepareDatabase([
            'users' => [$this->normalUser(), ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1, 'password' => 'x']],
        ]);
    }

    private function create(int $as, string $title): ResponseInterface
    {
        return $this->send($this->request('POST', '/api/hot-seat-items', [
            'authenticatedAs' => $as,
            'json' => ['data' => ['type' => 'hot-seat-items', 'attributes' => ['title' => $title]]],
        ]));
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $response): array
    {
        $json = json_decode((string) $response->getBody(), true);

        return is_array($json) ? $json : [];
    }

    #[Test]
    public function a_member_creates_an_item_and_everyone_sees_it_with_its_author(): void
    {
        $response = $this->create(2, 'First item');
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame('First item', $this->json($response)['data']['attributes']['title']);

        $list = $this->send($this->request('GET', '/api/hot-seat-items'));
        $this->assertSame(200, $list->getStatusCode(), (string) $list->getBody());
        $body = $this->json($list);
        $this->assertSame(['First item'], array_map(fn (array $row): string => $row['attributes']['title'], $body['data']));
        $this->assertSame('2', $body['data'][0]['relationships']['user']['data']['id']);
        $this->assertSame(['users'], array_column($body['included'], 'type'));
    }

    #[Test]
    public function a_guest_cannot_create_and_a_long_title_is_refused(): void
    {
        // Before the first request: the app reads settings once it boots.
        $this->setting('ernestdefoe-hot-seat.title_max_length', 5);

        // Through Flarum's API client, so the endpoint's own check answers (over HTTP a session-less
        // write already stops at the CSRF check).
        $guest = $this->app()->getContainer()->make(Client::class)->withActor(new Guest())->withErrorHandling()
            ->withBody(['data' => ['type' => 'hot-seat-items', 'attributes' => ['title' => 'Nope']]]);
        $this->assertSame(401, $guest->send('POST', '/hot-seat-items')->getStatusCode());
        $this->assertSame(0, $this->database()->table('hot_seat_items')->count());

        $this->assertSame(422, $this->create(2, 'Too long')->getStatusCode());
        $this->assertSame(201, $this->create(2, 'Short')->getStatusCode());
    }

    #[Test]
    public function only_the_owner_or_an_admin_deletes_an_item(): void
    {
        $id = $this->json($this->create(2, 'Mine'))['data']['id'];
        $delete = fn (int $as): ResponseInterface => $this->send($this->request('DELETE', "/api/hot-seat-items/$id", ['authenticatedAs' => $as]));

        $this->assertSame(403, $delete(3)->getStatusCode());
        $this->assertSame(204, $delete(2)->getStatusCode());

        $other = $this->json($this->create(3, 'Theirs'))['data']['id'];
        $this->assertSame(204, $this->send($this->request('DELETE', "/api/hot-seat-items/$other", ['authenticatedAs' => 1]))->getStatusCode());
    }

    #[Test]
    public function a_new_item_notifies_the_admins_and_their_notification_list_loads(): void
    {
        $this->assertSame(201, $this->create(2, 'Tell the admin')->getStatusCode());

        $notifications = $this->send($this->request('GET', '/api/notifications', ['authenticatedAs' => 1]));
        $this->assertSame(200, $notifications->getStatusCode(), (string) $notifications->getBody());
        $body = $this->json($notifications);
        $this->assertSame(['hotSeatItemCreated'], array_map(fn (array $row): string => $row['attributes']['contentType'], $body['data']));
        $this->assertContains('hot-seat-items', array_column($body['included'], 'type'));

        // The author is not told about their own item.
        $own = $this->json($this->send($this->request('GET', '/api/notifications', ['authenticatedAs' => 2])));
        $this->assertSame([], $own['data']);
    }
}
