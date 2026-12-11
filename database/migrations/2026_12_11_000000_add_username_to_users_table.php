<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique();
        });

        $usedUsernames = [];

        DB::table('users')->orderBy('id')->get(['id', 'email'])->each(function ($user) use (&$usedUsernames) {
            $baseUsername = substr(Str::slug(Str::before($user->email, '@')), 0, 200) ?: 'user';
            $username = $baseUsername;

            while (isset($usedUsernames[$username])) {
                $username = $baseUsername.'-'.$user->id;
                $baseUsername = $username;
            }

            $usedUsernames[$username] = true;

            DB::table('users')
                ->where('id', $user->id)
                ->update(['username' => $username]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_username_unique');
            $table->dropColumn('username');
        });
    }
};
