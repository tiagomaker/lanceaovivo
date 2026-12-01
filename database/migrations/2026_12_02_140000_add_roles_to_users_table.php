<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_master')->default(false)->after('password');
            $table->json('permissions')->nullable()->after('is_master');
        });

        // Accounts created before roles existed keep full access, and one of
        // them becomes the master so the panel always has an owner.
        DB::table('users')->update(['permissions' => json_encode(array_keys(User::PERMISSIONS))]);

        $master = DB::table('users')->where('email', 'admin@lanceaovivo.test')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        if ($master !== null) {
            DB::table('users')->where('id', $master)->update(['is_master' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_master', 'permissions']);
        });
    }
};
