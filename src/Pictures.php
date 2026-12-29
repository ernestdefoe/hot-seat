<?php

namespace ErnestDefoe\HotSeat;

use Flarum\Extend\ExtenderInterface;
use Flarum\Extension\Extension;
use Flarum\User\User;
use IanM\Gravatar\Gravatar;
use Illuminate\Contracts\Container\Container;

/**
 * The address of a member's picture, as the user resource hands it out: the one
 * they uploaded, or null for their initial. Registered in extend.php while
 * Gravatar (ianm-gravatar) is on, it follows that extension's settings. The User
 * needs its `email` loaded for that; no query is added.
 */
class Pictures implements ExtenderInterface
{
    private ?Container $container = null;

    public function extend(Container $container, ?Extension $extension = null): void
    {
        $container->resolving(self::class, function (self $pictures) use ($container) {
            $pictures->container = $container;
        });
    }

    public function of(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        // Fetched here, not in extend(): Gravatar needs the routes, which may still be being built then.
        $gravatar = $this->container?->make(Gravatar::class);

        return $gravatar !== null && $gravatar->usesGravatar($user) ? $gravatar->getForUser($user) : $user->avatar_url;
    }
}
