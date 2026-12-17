<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Laravel names every index and foreign key here (with the table prefix): never name one by hand.
return Migration::createTable('hot_seat_events', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('guest_user_id');
    $table->unsignedInteger('host_user_id')->nullable();
    $table->string('status', 20)->index();
    $table->unsignedSmallInteger('length_hours');
    $table->dateTime('starts_at');
    $table->dateTime('live_ends_at');
    $table->dateTime('last_word_ends_at');
    $table->boolean('heckles_enabled')->default(true);
    $table->string('wall_choice', 10)->default('ask');
    $table->boolean('on_wall')->default(false);
    $table->integer('heat')->default(0);
    $table->dateTime('responded_at')->nullable();
    $table->dateTime('paused_at')->nullable();
    $table->dateTime('ended_at')->nullable();
    $table->unsignedInteger('ended_by_user_id')->nullable();
    $table->dateTime('wall_asked_at')->nullable();
    $table->dateTime('created_at');

    $table->index(['guest_user_id', 'status']);
    $table->index(['host_user_id', 'status']);
    $table->foreign('guest_user_id')->references('id')->on('users')->cascadeOnDelete();
    $table->foreign('host_user_id')->references('id')->on('users')->nullOnDelete();
    $table->foreign('ended_by_user_id')->references('id')->on('users')->nullOnDelete();
});
