<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Flarum\Group\Group;

// Members can watch, take part and heckle; hosting and moderating start with moderators. The admin changes
// any of them on the Permissions page.
return Migration::addPermissions([
    'ernestdefoe-hot-seat.view' => Group::MEMBER_ID,
    'ernestdefoe-hot-seat.takePart' => Group::MEMBER_ID,
    'ernestdefoe-hot-seat.heckle' => Group::MEMBER_ID,
    'ernestdefoe-hot-seat.host' => Group::MODERATOR_ID,
    'ernestdefoe-hot-seat.moderate' => Group::MODERATOR_ID,
]);
