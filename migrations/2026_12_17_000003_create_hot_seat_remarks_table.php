<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Laravel names every index and foreign key here (with the table prefix): never name one by hand.
return Migration::createTable('hot_seat_remarks', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('event_id');
    $table->unsignedInteger('user_id')->nullable();
    $table->string('kind', 10);
    $table->text('content');
    $table->string('status', 10);
    $table->string('hidden_reason', 10)->nullable();
    $table->integer('burn_count')->default(0);
    $table->unsignedSmallInteger('report_count')->default(0);
    $table->dateTime('created_at');
    $table->dateTime('edited_at')->nullable();
    $table->dateTime('approved_at')->nullable();

    $table->index(['event_id', 'status', 'created_at']);
    $table->index(['user_id', 'kind', 'created_at']);
    $table->foreign('event_id')->references('id')->on('hot_seat_events')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
});
