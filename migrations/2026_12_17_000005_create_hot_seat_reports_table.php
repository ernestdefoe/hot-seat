<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// Laravel names every index and foreign key here (with the table prefix): never name one by hand.
return Migration::createTable('hot_seat_reports', function (Blueprint $table): void {
    $table->unsignedInteger('remark_id');
    $table->unsignedInteger('user_id');
    $table->dateTime('created_at');

    $table->primary(['remark_id', 'user_id']);
    $table->index('user_id');
    $table->foreign('remark_id')->references('id')->on('hot_seat_remarks')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
