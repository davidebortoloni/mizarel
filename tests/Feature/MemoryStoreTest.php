<?php

namespace Tests\Feature;

use App\Models\MemoryEntry;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** The rules of the memory: addresses, versions, history, archive. */
class MemoryStoreTest extends TestCase
{
    use RefreshDatabase;

    private MemoryStore $store;

    private User $mario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = app(MemoryStore::class);
        $this->mario = User::factory()->create(['name' => 'Mario']);
    }

    private function write(array $data): array
    {
        return $this->store->save([
            'type' => 'technical',
            'description' => 'Come si scrive il codice',
            'body' => 'Solo con ./lint.sh.',
            ...$data,
        ], 'Mario', $this->mario);
    }

    private function expectStatus(int $status, callable $callback, string $message = ''): void
    {
        try {
            $callback();
            $this->fail("Expected HTTP {$status}");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_an_entry_lives_at_scope_slash_name_and_the_same_name_can_exist_in_two_scopes(): void
    {
        $this->write(['address' => 'general/stile-codice']);
        $this->write(['address' => 'backend/stile-codice', 'body' => 'Nel backend anche phpstan.']);

        $this->assertSame('Solo con ./lint.sh.', $this->store->find('general/stile-codice')->body);
        $this->assertSame('Nel backend anche phpstan.', $this->store->find('BACKEND/stile-codice')->body);
        $this->assertSame(2, MemoryEntry::query()->count());
    }

    public function test_addresses_and_scopes_are_checked(): void
    {
        $this->expectStatus(422, fn () => $this->write(['address' => 'stile-codice']), 'invalid address «stile-codice»: use scope/name');
        $this->expectStatus(404, fn () => $this->write(['address' => 'inesistente/stile-codice']), 'scope not found: inesistente');
        $this->expectStatus(422, fn () => $this->write(['address' => 'general/Stile Codice!']), 'invalid name: only lowercase letters, digits and hyphens');
        $this->expectStatus(404, fn () => $this->store->find('general/manca'), 'entry not found: general/manca');
    }

    public function test_changing_an_entry_needs_the_version_that_was_read(): void
    {
        $this->write(['address' => 'general/stile-codice']);

        $this->expectStatus(409, fn () => $this->write(['address' => 'general/stile-codice', 'body' => 'Altro']), 'the entry general/stile-codice already exists (version 1)');
        $this->expectStatus(409, fn () => $this->write(['address' => 'general/stile-codice', 'body' => 'Altro', 'version' => 7]), 'the entry general/stile-codice changed in the meantime (it is now at version 1)');

        $result = $this->write(['address' => 'general/stile-codice', 'body' => 'Altro', 'version' => 1]);

        $this->assertTrue($result['changed']);
        $this->assertSame(2, $result['entry']->version);
        $this->assertSame('Solo con ./lint.sh.', $result['entry']->versions()->first()->body);
    }

    public function test_writing_the_same_text_again_changes_nothing(): void
    {
        $this->write(['address' => 'general/stile-codice']);
        $result = $this->write(['address' => 'general/stile-codice', 'version' => 1]);

        $this->assertFalse($result['changed']);
        $this->assertSame(1, $result['entry']->version);
    }

    public function test_an_entry_can_move_to_another_scope(): void
    {
        $this->write(['address' => 'general/diagnosi-video']);
        $result = $this->write(['address' => 'general/diagnosi-video', 'version' => 1, 'move_to' => 'media/diagnosi-video']);

        $this->assertSame('media/diagnosi-video', $result['entry']->address());
        $this->expectStatus(404, fn () => $this->store->find('general/diagnosi-video'));
    }

    public function test_append_archive_and_restore_keep_the_history(): void
    {
        $this->write(['address' => 'general/stile-codice']);

        $entry = $this->store->append('general/stile-codice', '16/12/2026: anche per le app satellite.', 'Alessio', null);
        $this->assertStringEndsWith("./lint.sh.\n\n16/12/2026: anche per le app satellite.", $entry->body);

        $this->store->setArchived('general/stile-codice', true, 'Mario', $this->mario);
        $this->expectStatus(409, fn () => $this->store->append('general/stile-codice', 'altro', 'Mario', $this->mario), 'the entry general/stile-codice is archived: restore it first');
        $this->assertCount(0, $this->store->list());
        $this->assertCount(1, $this->store->list(['archived' => true]));

        $this->store->setArchived('general/stile-codice', false, 'Mario', $this->mario);
        $entry = $this->store->find('general/stile-codice');

        $this->assertSame(4, $entry->version);
        $this->assertSame(['restore', 'archive', 'append'], $entry->versions()->pluck('event')->all());
    }

    public function test_list_filters_by_scope_type_and_text(): void
    {
        $this->write(['address' => 'general/stile-codice']);
        $this->write(['address' => 'media/ffmpeg', 'type' => 'reference', 'description' => 'Dove sta ffmpeg', 'body' => 'Sul server video.']);

        $this->assertSame(['media/ffmpeg'], $this->store->list(['scope' => 'media'])->map->address()->all());
        $this->assertSame(['media/ffmpeg'], $this->store->list(['type' => 'reference'])->map->address()->all());
        $this->assertSame(['general/stile-codice'], $this->store->list(['q' => 'lint.sh'])->map->address()->all());
    }

    public function test_delete_asks_for_the_address(): void
    {
        $this->write(['address' => 'general/stile-codice']);

        $this->expectStatus(422, fn () => $this->store->delete('general/stile-codice', 'stile-codice'), 'the confirmation must equal the address «general/stile-codice»');
        $this->assertSame(['address' => 'general/stile-codice', 'versions' => 0], $this->store->delete('general/stile-codice', 'general/stile-codice'));
    }
}
