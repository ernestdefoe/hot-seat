<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Laravel names every index and foreign key here (with the table prefix): never name one by hand.
return Migration::createTable('hot_seat_nogos', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('event_id');
    $table->string('text', 120);
    $table->unsignedTinyInteger('position');

    $table->index(['event_id', 'position']);
    $table->foreign('event_id')->references('id')->on('hot_seat_events')->cascadeOnDelete();
});
