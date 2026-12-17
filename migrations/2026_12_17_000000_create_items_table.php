<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Laravel names every index and foreign key here (with the table prefix): never name one by hand.
return Migration::createTable('hot_seat_items', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('user_id');
    $table->string('title', 200);
    $table->dateTime('created_at')->index();

    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
