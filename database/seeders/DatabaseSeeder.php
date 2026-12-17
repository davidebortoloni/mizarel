<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Mizarel seeds nothing: people join through invites and the content is
     * written by people and agents. A shared update script may run
     * `db:seed --force` on every project of the server, so this must stay empty
     * (Laravel's default seeder created a "Test User" with a known password).
     */
    public function run(): void
    {
    }
}
