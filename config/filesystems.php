<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // The uploaded documents. On the server this lives outside the code
        // (MIZAREL_FILES_ROOT, e.g. /var/lib/mizarel/files), so a deploy never
        // touches it. Files are only served through the document pages, which
        // check the login: never directly.
        'local' => [
            'driver' => 'local',
            'root' => env('MIZAREL_FILES_ROOT', storage_path('app/private')),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Where mizarel:backup puts the nightly copies: a private folder of an
        // S3-compatible storage (AWS S3, Cloudflare R2, DigitalOcean Spaces...).
        'backups' => [
            'driver' => 's3',
            'key' => env('STORAGE_KEY'),
            'secret' => env('STORAGE_SECRET'),
            'region' => env('STORAGE_REGION', 'us-east-1'),
            'bucket' => env('STORAGE_BUCKET'),
            'endpoint' => env('STORAGE_ENDPOINT'),
            'root' => env('MIZAREL_BACKUP_PREFIX', 'mizarel/backups'),
            'visibility' => 'private',
            'use_path_style_endpoint' => false,
            'throw' => true,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
