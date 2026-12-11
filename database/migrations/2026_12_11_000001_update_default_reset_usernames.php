<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private array $usernames = [
        'Aqila Aulia' => 'admin petugas',
        'Petugas Gudang' => 'petugas gudang',
    ];

    public function up(): void
    {
        foreach ($this->usernames as $name => $username) {
            $users = DB::table('users')->where('name', $name)->get(['id']);

            if ($users->count() !== 1) {
                continue;
            }

            $user = $users->first();
            $usernameTaken = DB::table('users')
                ->where('username', $username)
                ->where('id', '!=', $user->id)
                ->exists();

            if (! $usernameTaken) {
                DB::table('users')->where('id', $user->id)->update(['username' => $username]);
            }
        }
    }

    public function down(): void
    {
        $usedUsernames = [];

        DB::table('users')
            ->whereIn('username', array_values($this->usernames))
            ->orderBy('id')
            ->get(['id', 'email'])
            ->each(function ($user) use (&$usedUsernames) {
                $baseUsername = substr(Str::slug(Str::before($user->email, '@')), 0, 200) ?: 'user';
                $username = $baseUsername;

                while (isset($usedUsernames[$username])) {
                    $username = $baseUsername.'-'.$user->id;
                    $baseUsername = $username;
                }

                $usedUsernames[$username] = true;

                DB::table('users')->where('id', $user->id)->update(['username' => $username]);
            });
    }
};
