<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** mizarel:import loads entries and documents, skips what exists, and is all or nothing. */
class ImportContentTest extends TestCase
{
    use RefreshDatabase;

    private function file(array $data): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, json_encode($data));

        return $path;
    }

    public function test_entries_and_documents_are_imported_signed_and_skipped_the_second_time(): void
    {
        Storage::fake('local');
        User::factory()->create(['email' => 'paolo@example.test', 'name' => 'Paolo Neri']);
        $csv = tempnam(sys_get_temp_dir(), 'csv').'.csv';
        file_put_contents($csv, "vecchio,nuovo\n/tag/a,/tag/b\n");

        $path = $this->file([
            'entries' => [
                ['address' => 'comune/stile-codice', 'type' => 'rule', 'description' => 'Stile del codice', 'body' => 'Solo con ./lint.sh.', 'always' => true],
            ],
            'documents' => [
                ['address' => 'comune/consegna', 'title' => 'Consegna', 'description' => 'Lavori aperti', 'body' => '# Aperti'],
                ['address' => 'backend/mappa-tag', 'title' => 'Mappa tag', 'description' => 'Redirect dei tag', 'file' => $csv],
            ],
        ]);

        $this->artisan('mizarel:import', ['file' => $path, '--user' => 'paolo@example.test', '--label' => 'trasloco'])
            ->expectsOutputToContain('Creati 3, aggiornati 0, saltati 0.')
            ->assertSuccessful();

        $this->assertSame('trasloco (Paolo Neri)', MemoryEntry::query()->value('author'));
        $this->assertTrue(MemoryEntry::query()->value('always'));
        $this->assertStringContainsString('/tag/a,/tag/b', Document::query()->where('slug', 'mappa-tag')->value('body'));

        $this->artisan('mizarel:import', ['file' => $path])->expectsOutputToContain('Creati 0, aggiornati 0, saltati 3.')->assertSuccessful();
    }

    public function test_a_relative_file_path_is_read_next_to_the_json(): void
    {
        Storage::fake('local');
        $dir = sys_get_temp_dir().'/mizarel-bundle-'.uniqid();
        mkdir("{$dir}/files", 0777, true);
        file_put_contents("{$dir}/files/note.txt", 'Una nota sul server.');
        file_put_contents("{$dir}/trasloco.json", json_encode(['documents' => [
            ['address' => 'comune/nota', 'title' => 'Nota', 'description' => 'Una nota', 'file' => 'files/note.txt'],
        ]]));

        $this->artisan('mizarel:import', ['file' => "{$dir}/trasloco.json"])->expectsOutputToContain('Creati 1')->assertSuccessful();
        $this->assertSame('Una nota sul server.', Document::query()->value('body'));
    }

    public function test_update_writes_a_new_version_only_when_something_changed(): void
    {
        $this->artisan('mizarel:import', ['file' => $this->file(['entries' => [
            ['address' => 'comune/stile-codice', 'type' => 'rule', 'description' => 'Stile', 'body' => 'Uno'],
        ]])])->assertSuccessful();

        $this->artisan('mizarel:import', ['file' => $this->file(['entries' => [
            ['address' => 'comune/stile-codice', 'type' => 'rule', 'description' => 'Stile', 'body' => 'Due'],
        ]]), '--update' => true])->expectsOutputToContain('aggiornati 1')->assertSuccessful();

        $this->assertSame(2, MemoryEntry::query()->value('version'));
    }

    public function test_one_error_leaves_nothing_and_a_dry_run_writes_nothing(): void
    {
        $bad = $this->file(['entries' => [
            ['address' => 'comune/buona', 'type' => 'rule', 'description' => 'Buona', 'body' => 'Ok'],
            ['address' => 'inesistente/cattiva', 'type' => 'rule', 'description' => 'x', 'body' => 'y'],
        ]]);

        $this->artisan('mizarel:import', ['file' => $bad])->expectsOutputToContain('ambito inesistente')->assertFailed();
        $this->assertSame(0, MemoryEntry::query()->count());

        $good = $this->file(['entries' => [['address' => 'comune/buona', 'type' => 'rule', 'description' => 'Buona', 'body' => 'Ok']]]);
        $this->artisan('mizarel:import', ['file' => $good, '--dry-run' => true])->expectsOutputToContain('tutto valido')->assertSuccessful();
        $this->assertSame(0, MemoryEntry::query()->count());
    }
}
