<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Channels: public sign-ups that run their own broadcasts on the hosted
 * domain (meu.lanceaovivo.com.br/slug). Rows without a channel belong to the
 * main site, so everything that existed before stays where it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 30)->unique();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        foreach (['users', 'teams', 'games'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('channel_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'teams', 'games'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('channel_id');
            });
        }

        Schema::dropIfExists('channels');
    }
};
