<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\MemoryWriteTool;
use App\Mcp\Tools\ScopeSaveTool;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Whoever writes manages the scopes, from the page and from the agent, to reorganize the entries. */
class ScopesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_writer_reorganizes_with_the_agent_create_move_remove(): void
    {
        $luca = User::factory()->create(['role' => 'writer', 'name' => 'Luca Bianchi']);
        app(MemoryStore::class)->save(['address' => 'frontend/url-articoli', 'type' => 'technical', 'description' => 'URL degli articoli del negozio', 'body' => 'Schema.'], 'Luca', $luca);

        MizarelServer::actingAs($luca)->tool(ScopeSaveTool::class, ['key' => 'shop', 'name' => 'Shop', 'description' => 'Il frontend del negozio'])
            ->assertOk()->assertSee('Created: scope shop («Shop»): Il frontend del negozio');

        MizarelServer::actingAs($luca)->tool(MemoryWriteTool::class, [
            'address' => 'frontend/url-articoli', 'type' => 'technical', 'description' => 'URL degli articoli del negozio', 'body' => 'Schema.',
            'version' => 1, 'move_to' => 'shop/url-articoli',
        ])->assertOk();

        MizarelServer::actingAs($luca)->tool(ScopeSaveTool::class, ['key' => 'shop', 'remove' => true])
            ->assertHasErrors(['the scope shop still has 1 entries and 0 documents']);

        MizarelServer::actingAs($luca)->tool(ScopeSaveTool::class, ['key' => 'shop', 'description' => 'Il frontend Nuxt del negozio'])
            ->assertOk()->assertSee('Updated: scope shop («Shop»): Il frontend Nuxt del negozio');

        // An emptied scope goes away, with the history of the entries that left it.
        MizarelServer::actingAs($luca)->tool(ScopeSaveTool::class, ['key' => 'temporaneo', 'name' => 'Prova', 'description' => 'x'])->assertOk();
        MizarelServer::actingAs($luca)->tool(MemoryWriteTool::class, [
            'address' => 'shop/url-articoli', 'type' => 'technical', 'description' => 'URL degli articoli del negozio', 'body' => 'Schema.',
            'version' => 2, 'move_to' => 'temporaneo/url-articoli',
        ])->assertOk();
        MizarelServer::actingAs($luca)->tool(MemoryWriteTool::class, [
            'address' => 'temporaneo/url-articoli', 'type' => 'technical', 'description' => 'URL degli articoli del negozio', 'body' => 'Schema.',
            'version' => 3, 'move_to' => 'shop/url-articoli',
        ])->assertOk();
        MizarelServer::actingAs($luca)->tool(ScopeSaveTool::class, ['key' => 'temporaneo', 'remove' => true])->assertOk()->assertSee('Scope temporaneo removed.');
        $this->assertFalse(Scope::query()->where('key', 'temporaneo')->exists());
        $this->assertSame('shop', MemoryEntry::query()->first()->scope->key);

        MizarelServer::actingAs($luca)->tool(ScopeSaveTool::class, ['key' => 'general', 'remove' => true])->assertHasErrors(['«general» cannot be removed']);
        MizarelServer::actingAs($luca)->tool(ScopeSaveTool::class, ['key' => 'Shop!', 'name' => 'x', 'description' => 'x'])->assertHasErrors(['invalid key: only lowercase letters, digits and hyphens']);
    }

    public function test_sub_scopes_one_level_deep_and_what_they_change(): void
    {
        $writer = User::factory()->create(['role' => 'writer']);
        $store = app(MemoryStore::class);
        $tool = fn (array $arguments) => MizarelServer::actingAs($writer)->tool(ScopeSaveTool::class, $arguments);

        $tool(['key' => 'platform', 'name' => 'Platform', 'description' => 'Quello che vale per tutte le app Platform'])->assertOk();
        $tool(['key' => 'audio', 'name' => 'Audio', 'description' => 'Gli audio', 'parent' => 'platform'])->assertOk()->assertSee('Created: scope audio under platform');
        $tool(['key' => 'importer', 'name' => 'Importer', 'description' => 'Le agenzie', 'parent' => 'platform'])->assertOk()->assertSee('Updated: scope importer under platform');
        $tool(['key' => 'backend', 'parent' => 'platform'])->assertOk()->assertSee('Updated: scope backend under platform');

        // One level only, and `general` stays out of it.
        $tool(['key' => 'parser', 'name' => 'x', 'description' => 'x', 'parent' => 'importer'])->assertHasErrors(['importer is already a sub-scope']);
        $tool(['key' => 'platform', 'parent' => 'frontend'])->assertHasErrors(['platform has sub-scopes: it cannot go under another scope']);
        $tool(['key' => 'general', 'parent' => 'platform'])->assertHasErrors(['«general» has no sub-scopes']);
        $tool(['key' => 'media', 'parent' => 'nessuno'])->assertHasErrors(['parent scope not found: nessuno']);
        $tool(['key' => 'platform', 'remove' => true])->assertHasErrors(['the scope platform has sub-scopes']);

        $store->save(['address' => 'platform/stile-codice', 'type' => 'rule', 'description' => 'Come si scrive il codice in ogni app Platform', 'body' => 'lint.sh'], 'Luca', $writer);
        $store->save(['address' => 'importer/parser', 'type' => 'technical', 'description' => 'I parser delle agenzie', 'body' => 'Uno per agenzia.'], 'Luca', $writer);
        $store->save(['address' => 'frontend/nuxt', 'type' => 'technical', 'description' => 'Il frontend in Nuxt', 'body' => 'Nuxt 3.'], 'Luca', $writer);

        // The parent's list shows its sub-scopes' entries; a sub-scope only its own.
        $this->assertEqualsCanonicalizing(['platform/stile-codice', 'importer/parser'], $store->list(['scope' => 'platform'])->map->address()->all());
        $this->assertSame(['importer/parser'], $store->list(['scope' => 'importer'])->map->address()->all());

        // Working on importer, the agent gets importer, its parent and general in the index; the rest is counted.
        $context = app(\App\Services\Memory\MemoryContext::class)->build(scopeKey: 'importer');
        $this->assertStringContainsString('- platform/stile-codice: Come si scrive il codice', $context);
        $this->assertStringContainsString('- importer/parser: I parser', $context);
        $this->assertStringNotContainsString('frontend/nuxt', $context);
        $this->assertStringContainsString('  - `importer`: Le agenzie **(the one of this conversation)**', $context);

        // The sidebar: tree order, a parent counts its sub-scopes too.
        $nav = collect($this->actingAs($writer)->get('/')->viewData('page')['props']['navScopes']);
        $platform = $nav->firstWhere('key', 'platform');
        $this->assertSame([null, 2], [$platform['parent'], $platform['entries']]);
        $this->assertSame('platform', $nav->firstWhere('key', 'importer')['parent']);
        $keys = $nav->pluck('key')->values();
        $this->assertSame(['platform', 'backend', 'importer', 'audio'], $keys->slice($keys->search('platform'), 4)->values()->all());

        // From the page: back on top.
        $importer = Scope::query()->where('key', 'importer')->first();
        $this->actingAs($writer)->put("/scopes/{$importer->id}", ['name' => 'Importer', 'description' => 'Le agenzie', 'position' => 50, 'parent' => ''])
            ->assertSessionHas('status', 'Scope importer updated.');
        $this->assertNull($importer->refresh()->parent_id);
    }

    public function test_a_reader_sees_the_scopes_but_cannot_change_them(): void
    {
        $reader = User::factory()->create(['role' => 'reader']);

        MizarelServer::actingAs($reader)->tool(ScopeSaveTool::class, ['key' => 'x', 'name' => 'x', 'description' => 'x'])
            ->assertHasErrors();

        $this->actingAs($reader)->get('/scopes')->assertOk();
        $this->actingAs($reader)->post('/scopes', ['key' => 'x', 'name' => 'x', 'description' => 'x'])->assertForbidden();
    }

    public function test_a_writer_manages_them_from_the_page(): void
    {
        $writer = User::factory()->create(['role' => 'writer']);

        $this->actingAs($writer)->post('/scopes', ['key' => 'shop', 'name' => 'Shop', 'description' => 'Il frontend del negozio'])
            ->assertSessionHas('status', 'Scope shop created.');
        $scope = Scope::query()->where('key', 'shop')->first();

        $this->actingAs($writer)->put("/scopes/{$scope->id}", ['name' => 'Shop (frontend)', 'description' => 'Nuxt', 'position' => 50])
            ->assertSessionHas('status', 'Scope shop updated.');
        $this->assertSame('Shop (frontend)', $scope->refresh()->name);

        $this->actingAs($writer)->post('/scopes', ['key' => 'shop', 'name' => 'x', 'description' => 'x'])->assertSessionHasErrors('key');

        config(['mizarel.repository_docs.repositories' => ['backend' => ['scope' => 'backend', 'branch' => 'dev']]]);
        $this->actingAs($writer)->delete("/scopes/{$scope->id}")->assertSessionHas('status', 'Scope shop removed.');
        $platform = Scope::query()->where('key', 'backend')->first();
        $this->actingAs($writer)->delete("/scopes/{$platform->id}")->assertSessionHasErrors('scope');
    }
}
