<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('home_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('away_team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('competition');
            $table->string('round')->nullable();
            $table->string('venue')->nullable();
            $table->string('referee')->nullable();
            $table->dateTime('kickoff_at');
            $table->string('status', 20)->default('scheduled');
            $table->timestamp('period_started_at')->nullable();
            $table->unsignedTinyInteger('home_score')->default(0);
            $table->unsignedTinyInteger('away_score')->default(0);
            $table->string('home_formation', 10)->default('4-3-3');
            $table->string('away_formation', 10)->default('4-4-2');
            $table->json('stats')->nullable();
            $table->timestamps();

            $table->index(['status', 'kickoff_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
