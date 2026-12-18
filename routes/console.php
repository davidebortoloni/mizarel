<?php

use Illuminate\Support\Facades\Schedule;

// The nightly copy of database and documents to the S3 storage (see Backup).
// On the server the scheduler runs from cron every minute (deploy/cron.d/mizarel).
Schedule::command('mizarel:backup')
    ->dailyAt('03:15')
    ->timezone(config('mizarel.timezone'))
    ->withoutOverlapping()
    ->when(fn () => filled(config('filesystems.disks.backups.bucket')));

// Personal keys that expired more than 30 days ago are deleted (they already stopped working).
Schedule::command('sanctum:prune-expired --hours=720')
    ->dailyAt('03:45')
    ->timezone(config('mizarel.timezone'));
