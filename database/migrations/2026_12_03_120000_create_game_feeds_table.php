<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One online source per match. The scheduler polls it and fills in the
        // score, clock, events, narration, lineups and stats on its own.
        Schema::create('game_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('external_id', 64);
            $table->string('league', 64)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('interval_seconds')->default(60);
            $table->json('options')->nullable();
            // Imported lances the narrator deleted, so a later sync doesn't bring them back.
            $table->json('dismissed')->nullable();
            $table->string('lineup_hash', 64)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('next_sync_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamps();

            $table->index(['enabled', 'next_sync_at']);
            $table->index(['provider', 'external_id']);
        });

        Schema::table('game_events', function (Blueprint $table) {
            // Where an imported lance came from; null for anything typed in the panel.
            $table->string('source', 20)->nullable()->after('text');
            $table->string('external_id', 64)->nullable()->after('source');
            // Set when the narrator edits an imported lance, so syncs stop overwriting it.
            $table->boolean('locked')->default(false)->after('external_id');

            $table->unique(['game_id', 'source', 'external_id']);
        });

        foreach (['teams', 'players'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Provider-prefixed id, e.g. "espn:819", to match the same club or player next time.
                $table->string('external_id', 64)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['teams', 'players'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['external_id']);
                $table->dropColumn('external_id');
            });
        }

        Schema::table('game_events', function (Blueprint $table) {
            $table->dropUnique(['game_id', 'source', 'external_id']);
            $table->dropColumn(['source', 'external_id', 'locked']);
        });

        Schema::dropIfExists('game_feeds');
    }
};
