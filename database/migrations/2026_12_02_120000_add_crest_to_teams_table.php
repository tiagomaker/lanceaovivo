<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('crest_shape', 16)->default('classic')->after('secondary_color');
            // An official crest is either an uploaded file on the public disk or a link to an image elsewhere.
            $table->string('crest_path')->nullable()->after('crest_shape');
            $table->string('crest_link', 2048)->nullable()->after('crest_path');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn(['crest_shape', 'crest_path', 'crest_link']);
        });
    }
};
