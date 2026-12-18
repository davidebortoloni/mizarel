<?php

namespace Tests;

use App\Support\Markdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** The scopes of an example team, next to `general` that every install has. */
    private const EXAMPLE_SCOPES = [
        ['backend', 'Backend', 'Il backend e le sue API.', 20],
        ['media', 'Media', 'Il servizio video.', 30],
        ['importer', 'Importer', 'Import dei dati dei partner.', 40],
        ['services', 'Servizi', 'I servizi di contorno.', 50],
        ['frontend', 'Frontend', 'I siti e i temi.', 60],
        ['billing', 'Fatturazione', 'Il gestionale della fatturazione.', 70],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // The addresses Markdown links are cached per process: every test starts clean.
        Markdown::forget();

        // Pages are tested through the data Inertia gives to Vue, not through the built assets.
        $this->withoutVite();

        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            $this->createExampleScopes();
        }
    }

    private function createExampleScopes(): void
    {
        $now = now();

        foreach (self::EXAMPLE_SCOPES as [$key, $name, $description, $position]) {
            DB::table('scopes')->insertOrIgnore([
                'key' => $key, 'name' => $name, 'description' => $description, 'position' => $position,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
