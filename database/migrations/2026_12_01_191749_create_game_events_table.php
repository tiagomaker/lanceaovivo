<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('player_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('related_player_id')->nullable()->constrained('players')->nullOnDelete();
            $table->string('type', 20);
            $table->string('period', 20)->nullable();
            $table->unsignedTinyInteger('minute')->default(0);
            $table->unsignedTinyInteger('extra_minute')->nullable();
            $table->text('text')->nullable();
            $table->timestamps();

            $table->index(['game_id', 'minute']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_events');
    }
};
