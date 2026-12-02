<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // Polls and reactions on the public match page; the narrator can switch them off.
            $table->boolean('interactions_enabled')->default(true)->after('show_stats');
        });

        // "Quem vence?" and "Craque do jogo". One vote per visitor per poll; voting again changes it.
        Schema::create('game_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('choice', 20);
            // HMAC of the anonymous visitor cookie, never the cookie itself.
            $table->char('voter', 64);
            $table->timestamps();

            $table->unique(['game_id', 'kind', 'voter']);
            $table->index(['game_id', 'kind', 'choice']);
        });

        Schema::create('event_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_event_id')->constrained()->cascadeOnDelete();
            $table->string('emoji', 12);
            $table->char('voter', 64);
            $table->timestamps();

            $table->unique(['game_event_id', 'emoji', 'voter']);
            $table->index('game_id');
        });

        // Browsers that asked for a notification when a match has a goal.
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->timestamps();
        });

        Schema::create('game_push_subscription', function (Blueprint $table) {
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('push_subscription_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['game_id', 'push_subscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_push_subscription');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('event_reactions');
        Schema::dropIfExists('game_votes');

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('interactions_enabled');
        });
    }
};
