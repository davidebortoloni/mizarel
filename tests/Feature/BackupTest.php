<?php

namespace Tests\Feature;

use App\Models\MemoryEntry;
use App\Models\Scope;
use Illuminate\Support\Facades\Log;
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

    /** @var list<string> */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseFile = tempnam(sys_get_temp_dir(), 'mizarel').'.sqlite';
        touch($this->databaseFile);
        config(['database.connections.sqlite.database' => $this->databaseFile, 'mizarel.backup_password' => '']);
        $this->app['db']->purge('sqlite');
        $this->artisan('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        $this->app['db']->disconnect('sqlite');
        foreach ([...glob($this->databaseFile.'*'), ...$this->temporary] as $file) {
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
            'scope_id' => Scope::query()->where('key', 'general')->value('id'),
            'name' => 'stile-codice', 'type' => 'rule', 'description' => 'Stile', 'body' => 'Solo con ./lint.sh', 'author' => 'Paolo',
        ]);

        foreach (['2026-12-01-031500', '2026-12-02-031500', '2026-12-03-031500'] as $old) {
            Storage::disk('backups')->put("mizarel-{$old}.zip", 'old');
        }

        $this->artisan('mizarel:backup', ['--keep' => 2])
            ->expectsOutputToContain('database and 1 document files. Old copies removed: 2.')
            ->assertSuccessful();

        $files = Storage::disk('backups')->files();
        $this->assertCount(2, $files);
        $this->assertContains('mizarel-2026-12-03-031500.zip', $files);

        $zip = $this->openBackup(collect($files)->first(fn ($f) => $f !== 'mizarel-2026-12-03-031500.zip'));

        $this->assertSame('pdf', $zip->getFromName('files/documents/1/v1-specifica.pdf'));
        $copy = $this->temporaryFile($zip->getFromName('database.sqlite'));
        $zip->close();

        $pdo = new \PDO('sqlite:'.$copy);
        $this->assertSame('Solo con ./lint.sh', $pdo->query("select body from memory_entries where name = 'stile-codice'")->fetchColumn());
    }

    public function test_without_a_password_the_backup_warns_that_it_is_not_encrypted(): void
    {
        Storage::fake('backups');
        Storage::fake('local');
        Log::spy();

        $this->artisan('mizarel:backup')
            ->expectsOutputToContain('The backup is NOT encrypted')
            ->assertSuccessful();

        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'NOT encrypted'))->once();
        $this->assertCount(1, Storage::disk('backups')->files());
    }

    public function test_with_a_password_every_file_is_encrypted_with_aes_256(): void
    {
        if (! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)) {
            $this->markTestSkipped('The zip extension here cannot encrypt with AES-256.');
        }

        Storage::fake('backups');
        Storage::fake('local');
        Storage::disk('local')->put('documents/1/v1-specifica.pdf', 'pdf');
        config(['mizarel.backup_password' => 'correct horse battery staple']);

        $this->artisan('mizarel:backup')
            ->doesntExpectOutputToContain('NOT encrypted')
            ->assertSuccessful();

        $zip = $this->openBackup(Storage::disk('backups')->files()[0]);
        $this->assertSame(2, $zip->numFiles);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertSame(ZipArchive::EM_AES_256, $zip->statIndex($i)['encryption_method'], $zip->getNameIndex($i));
        }

        // Without the password nothing can be read, with it everything can.
        $this->assertFalse($zip->getFromName('files/documents/1/v1-specifica.pdf'));
        $this->assertFalse($zip->getFromName('database.sqlite'));

        $zip->setPassword('wrong password');
        $this->assertFalse($zip->getFromName('files/documents/1/v1-specifica.pdf'));

        $zip->setPassword('correct horse battery staple');
        $this->assertSame('pdf', $zip->getFromName('files/documents/1/v1-specifica.pdf'));
        $this->assertStringStartsWith('SQLite format 3', (string) $zip->getFromName('database.sqlite'));
        $zip->close();
    }

    /** A zip of the fake backups disk, copied to a local file and opened. */
    private function openBackup(string $name): ZipArchive
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->temporaryFile(Storage::disk('backups')->get($name))));

        return $zip;
    }

    private function temporaryFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mizarel-test');
        file_put_contents($path, $content);
        $this->temporary[] = $path;

        return $path;
    }
}
