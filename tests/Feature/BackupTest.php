<?php

namespace Tests\Feature;

use App\Models\MemoryEntry;
use App\Models\Scope;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * mizarel:backup copies the SQLite file and the documents into a zip on the
 * backups disk, and keeps only the newest copies. It needs a database file
 * (VACUUM INTO does not work on an in-memory database), so it makes its own.
 */
class BackupTest extends TestCase
{
    private string $databaseFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseFile = tempnam(sys_get_temp_dir(), 'mizarel').'.sqlite';
        touch($this->databaseFile);
        config(['database.connections.sqlite.database' => $this->databaseFile]);
        $this->app['db']->purge('sqlite');
        $this->artisan('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        $this->app['db']->disconnect('sqlite');
        foreach (glob($this->databaseFile.'*') as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_the_backup_has_the_database_and_the_documents_and_old_copies_go(): void
    {
        Storage::fake('backups');
        Storage::fake('local');
        Storage::disk('local')->put('documents/1/v1-specifica.pdf', 'pdf');

        MemoryEntry::query()->create([
            'scope_id' => Scope::query()->where('key', 'comune')->value('id'),
            'name' => 'stile-codice', 'type' => 'rule', 'description' => 'Stile', 'body' => 'Solo con ./lint.sh', 'author' => 'Paolo',
        ]);

        foreach (['2026-12-01-031500', '2026-12-02-031500', '2026-12-03-031500'] as $old) {
            Storage::disk('backups')->put("mizarel-{$old}.zip", 'old');
        }

        $this->artisan('mizarel:backup', ['--keep' => 2])
            ->expectsOutputToContain('database e 1 file di documenti. Copie vecchie tolte: 2.')
            ->assertSuccessful();

        $files = Storage::disk('backups')->files();
        $this->assertCount(2, $files);
        $this->assertContains('mizarel-2026-12-03-031500.zip', $files);

        $new = collect($files)->first(fn ($f) => $f !== 'mizarel-2026-12-03-031500.zip');
        $zipPath = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($zipPath, Storage::disk('backups')->get($new));
        $zip = new ZipArchive;
        $zip->open($zipPath);

        $this->assertSame('pdf', $zip->getFromName('files/documents/1/v1-specifica.pdf'));
        $copy = tempnam(sys_get_temp_dir(), 'db');
        file_put_contents($copy, $zip->getFromName('database.sqlite'));
        $zip->close();

        $pdo = new \PDO('sqlite:'.$copy);
        $this->assertSame('Solo con ./lint.sh', $pdo->query("select body from memory_entries where name = 'stile-codice'")->fetchColumn());

        unlink($zipPath);
        unlink($copy);
    }
}
