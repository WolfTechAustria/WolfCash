<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Kassen, auf denen schon kassiert wurde, sind eingerichtet: Der Hinweis
 * auf der Übersicht bleibt dort aus (der Button „Einrichtung“ bleibt).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('payments')->exists()
            || DB::table('settings')->where('key', 'setup_progress')->exists()) {
            return;
        }

        $progress = ['all' => ['hidden' => true]];

        foreach (DB::table('clubs')->pluck('id') as $clubId) {
            $progress['club:'.$clubId] = ['hidden' => true];
        }

        DB::table('settings')->insert([
            'key' => 'setup_progress',
            'value' => json_encode($progress),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget('setting:setup_progress');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'setup_progress')->delete();
    }
};
