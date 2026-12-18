<?php

namespace App\Providers;

use App\Database\SQLiteConnection;
use Illuminate\Database\Connection;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // SQLite transactions that take the write lock at their start, on PHP 8.3 too.
        Connection::resolverFor('sqlite', fn ($pdo, $database, $prefix, $config) => new SQLiteConnection($pdo, $database, $prefix, $config));
    }

    public function boot(): void
    {
        //
    }
}
