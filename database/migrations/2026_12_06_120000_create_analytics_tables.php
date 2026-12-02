<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audience numbers for the site master. Visitors are only ever stored as the
 * HMAC of their anonymous cookie. Page ids are plain columns, not foreign
 * keys, so a deleted game or channel keeps its history.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Page views, one row per page per hour (UTC).
        Schema::create('analytics_hourly', function (Blueprint $table) {
            $table->id();
            $table->dateTime('hour');
            $table->string('page', 40);
            $table->unsignedBigInteger('game_id')->nullable();
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->unsignedInteger('views')->default(0);

            $table->unique(['hour', 'page']);
            $table->index('game_id');
            $table->index('channel_id');
        });

        // Who is on the site now: one row per visitor, the page they are on.
        Schema::create('analytics_presence', function (Blueprint $table) {
            $table->char('visitor', 64)->primary();
            $table->string('page', 40);
            $table->unsignedBigInteger('game_id')->nullable();
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->dateTime('last_seen_at')->index();
        });

        // One row per visitor per day (São Paulo time): where they came from and on what.
        Schema::create('analytics_visitors', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->char('visitor', 64);
            $table->string('source', 40);
            $table->string('device', 10);
            $table->string('first_page', 40);

            $table->unique(['day', 'visitor']);
        });

        // Distinct people per page.
        Schema::create('analytics_page_visitors', function (Blueprint $table) {
            $table->string('page', 40);
            $table->char('visitor', 64);
            $table->date('day');

            $table->primary(['page', 'visitor']);
            $table->index('day');
        });

        // People online, counted every minute by the scheduler.
        Schema::create('analytics_online', function (Blueprint $table) {
            $table->dateTime('minute')->primary();
            $table->unsignedInteger('online');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_online');
        Schema::dropIfExists('analytics_page_visitors');
        Schema::dropIfExists('analytics_visitors');
        Schema::dropIfExists('analytics_presence');
        Schema::dropIfExists('analytics_hourly');
    }
};
