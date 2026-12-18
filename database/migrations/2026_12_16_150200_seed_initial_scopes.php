<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The scope Mizarel starts with: the shared one. The others (one per
 * project or area of work) are created from the Ambiti page or by the agents.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('scopes')->insertOrIgnore([
            'key' => 'general',
            'name' => 'General',
            'description' => 'True for every project: people, environments and servers, ways of working.',
            'position' => 10,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // The scope may hold entries by now: it is not removed.
    }
};
