<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Laravel names every index and foreign key here (with the table prefix): never name one by hand.
return Migration::createTable('hot_seat_awards', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('event_id');
    $table->unsignedInteger('user_id');
    $table->string('kind', 12);
    $table->unsignedInteger('remark_id')->nullable();

    $table->unique(['event_id', 'kind']);
    $table->index('user_id');
    $table->foreign('event_id')->references('id')->on('hot_seat_events')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    $table->foreign('remark_id')->references('id')->on('hot_seat_remarks')->nullOnDelete();
});
