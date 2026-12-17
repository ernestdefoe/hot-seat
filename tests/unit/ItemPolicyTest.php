<?php

declare(strict_types=1);

namespace ErnestDefoe\HotSeat\Tests\unit;

use ErnestDefoe\HotSeat\Access\ItemPolicy;
use ErnestDefoe\HotSeat\Item;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\Guest;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ItemPolicyTest extends TestCase
{
    private function item(int $ownerId): Item
    {
        $item = new Item();
        $item->user_id = $ownerId;

        return $item;
    }

    private function user(int $id): User
    {
        $user = new User();
        $user->id = $id;

        return $user;
    }

    #[Test]
    public function the_owner_may_delete_their_item(): void
    {
        $this->assertSame(AbstractPolicy::ALLOW, (new ItemPolicy())->delete($this->user(2), $this->item(2)));
    }

    #[Test]
    public function anyone_else_falls_through_to_the_forum_rules(): void
    {
        $policy = new ItemPolicy();

        $this->assertNull($policy->delete($this->user(3), $this->item(2)));
        $this->assertNull($policy->delete(new Guest(), $this->item(0)));
    }
}
