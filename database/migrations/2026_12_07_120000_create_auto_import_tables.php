<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Site-wide switches the master changes from the panel.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        // Every match the automatic import found and tried, so a match is
        // imported once: one the master deletes afterwards is not brought back.
        Schema::create('auto_imports', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('external_id', 64);
            $table->string('league', 60);
            $table->string('home', 80);
            $table->string('away', 80);
            $table->timestamp('kickoff_at')->nullable();
            $table->string('status', 20);
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_id']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_imports');
        Schema::dropIfExists('settings');
    }
};
