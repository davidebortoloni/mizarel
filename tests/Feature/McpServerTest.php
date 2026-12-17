<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\DocReadTool;
use App\Mcp\Tools\DocSearchTool;
use App\Mcp\Tools\DocWriteTool;
use App\Mcp\Tools\MemoryAppendTool;
use App\Mcp\Tools\MemoryArchiveTool;
use App\Mcp\Tools\MemoryContextTool;
use App\Mcp\Tools\MemoryReadTool;
use App\Mcp\Tools\MemorySearchTool;
use App\Mcp\Tools\MemoryWriteTool;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mizarel the way the agents use it: they read, they write by themselves
 * (signed «agente (name)»), a reader only reads, and the endpoint needs the key.
 */
class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'writer', string $name = 'Luca Bianchi'): User
    {
        return User::factory()->create(['role' => $role, 'name' => $name]);
    }

    private function entry(string $scope, array $attributes = []): MemoryEntry
    {
        return MemoryEntry::query()->create([
            'scope_id' => Scope::query()->where('key', $scope)->value('id'),
            'name' => 'stile-codice',
            'type' => 'rule',
            'description' => 'Come si scrive il codice',
            'body' => 'Solo con ./lint.sh, mai a mano.',
            'author' => 'Paolo',
            ...$attributes,
        ]);
    }

    public function test_context_search_and_read(): void
    {
        $this->entry('comune', ['name' => 'ambienti', 'always' => true, 'body' => 'Orione è lo sviluppo, Vega la demo.']);
        $this->entry('comune');
        $this->entry('media', ['name' => 'ffmpeg', 'description' => 'Dove sta ffmpeg', 'body' => 'Sul server video.']);

        MizarelServer::actingAs($this->user())->tool(MemoryContextTool::class)
            ->assertOk()
            ->assertSee(['Mizarel', 'Orione è lo sviluppo', '- comune/stile-codice: Come si scrive il codice', '- media/ffmpeg: Dove sta ffmpeg', '`media`']);

        MizarelServer::actingAs($this->user())->tool(MemorySearchTool::class, ['query' => 'codice'])
            ->assertOk()->assertSee('comune/stile-codice')->assertDontSee('media/ffmpeg');

        MizarelServer::actingAs($this->user())->tool(MemorySearchTool::class, ['scope' => 'media'])
            ->assertOk()->assertSee('media/ffmpeg')->assertDontSee('comune/stile-codice');

        MizarelServer::actingAs($this->user())->tool(MemoryReadTool::class, ['address' => 'comune/stile-codice'])
            ->assertOk()->assertSee(['comune/stile-codice', 'versione 1', 'mai a mano']);

        MizarelServer::actingAs($this->user())->tool(MemoryReadTool::class, ['address' => 'comune/manca'])
            ->assertHasErrors(['voce inesistente']);
    }

    public function test_context_with_a_scope_puts_it_first_and_rejects_an_unknown_one(): void
    {
        $this->entry('media', ['name' => 'ffmpeg', 'description' => 'Dove sta ffmpeg']);
        $this->entry('backend', ['name' => 'regola-cms', 'always' => true, 'body' => 'Regola del CMS']);

        $text = MizarelServer::actingAs($this->user())->tool(MemoryContextTool::class, ['scope' => 'media'])
            ->assertOk()->assertSee('(quello di questa conversazione)')->assertDontSee('Regola del CMS');

        MizarelServer::actingAs($this->user())->tool(MemoryContextTool::class, ['scope' => 'boh'])
            ->assertHasErrors(['ambito inesistente']);
    }

    public function test_writes_are_signed_and_a_stale_version_is_refused(): void
    {
        $luca = $this->user();

        MizarelServer::actingAs($luca)->tool(MemoryWriteTool::class, [
            'address' => 'frontend/build-temi',
            'type' => 'technical',
            'description' => 'Come si compilano i temi',
            'body' => 'npm run build nel tema.',
        ])->assertOk()->assertSee('Creata: frontend/build-temi, versione 1');

        $this->assertSame('agente (Luca Bianchi)', MemoryEntry::query()->value('author'));

        MizarelServer::actingAs($luca)->tool(MemoryWriteTool::class, [
            'address' => 'frontend/build-temi', 'type' => 'technical', 'description' => 'x', 'body' => 'y',
        ])->assertHasErrors(['esiste già (versione 1)']);

        MizarelServer::actingAs($luca)->tool(MemoryAppendTool::class, ['address' => 'frontend/build-temi', 'body' => '16/12/2026: anche per EASE.'])
            ->assertOk()->assertSee('versione 2');

        MizarelServer::actingAs($luca)->tool(MemoryArchiveTool::class, ['address' => 'frontend/build-temi'])
            ->assertOk()->assertSee('Archiviata');

        MizarelServer::actingAs($luca)->tool(MemoryReadTool::class, ['address' => 'frontend/build-temi', 'history' => true])
            ->assertOk()->assertSee(['ARCHIVIATA', 'Versioni precedenti', '(append)']);
    }

    public function test_a_reader_does_not_see_the_tools_that_write_and_cannot_call_them(): void
    {
        $reader = $this->user('reader', 'Andrea Zanni');

        MizarelServer::actingAs($reader)->tools()
            ->assertRegistered([MemoryContextTool::class, MemoryReadTool::class, DocReadTool::class])
            ->assertNotRegistered([MemoryWriteTool::class, MemoryAppendTool::class, MemoryArchiveTool::class, DocWriteTool::class]);

        MizarelServer::actingAs($this->user())->tools()->assertRegistered([MemoryWriteTool::class, DocWriteTool::class]);

        MizarelServer::actingAs($reader)->tool(MemoryContextTool::class)->assertOk()->assertSee('sola lettura');
        $this->assertSame(0, MemoryEntry::query()->count());
    }

    public function test_documents_are_written_searched_and_read_in_parts(): void
    {
        $writer = $this->user();
        $body = "# Passaggio di consegne\n\n".str_repeat('Media Gallery e tracciamento dei file. ', 2000);

        MizarelServer::actingAs($writer)->tool(DocWriteTool::class, [
            'address' => 'backend/consegne-media-gallery',
            'title' => 'Consegne Media Gallery',
            'description' => 'Cosa resta da fare sulla Media Gallery',
            'body' => $body,
        ])->assertOk()->assertSee(['Creato: backend/consegne-media-gallery', '/documenti/backend/consegne-media-gallery']);

        MizarelServer::actingAs($writer)->tool(DocSearchTool::class, ['query' => 'tracciamento'])
            ->assertOk()->assertSee('backend/consegne-media-gallery (testo, versione 1)');

        MizarelServer::actingAs($writer)->tool(DocReadTool::class, ['address' => 'backend/consegne-media-gallery'])
            ->assertOk()->assertSee(['parte 1 di 7', '# Passaggio di consegne']);

        MizarelServer::actingAs($writer)->tool(DocReadTool::class, ['address' => 'backend/consegne-media-gallery', 'part' => 8])
            ->assertHasErrors(['7 parti']);

        MizarelServer::actingAs($writer)->tool(DocWriteTool::class, [
            'address' => 'backend/consegne-media-gallery', 'title' => 'Consegne', 'description' => 'x', 'body' => 'nuovo',
        ])->assertHasErrors(['esiste già (versione 1)']);
    }

    public function test_the_endpoint_needs_a_key_with_the_mcp_ability_of_an_active_user(): void
    {
        $initialize = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1'],
        ]];

        $this->postJson('/mcp', $initialize)->assertUnauthorized();

        $user = $this->user();
        $wrong = $user->createToken('altro', ['altro'])->plainTextToken;
        $this->postJson('/mcp', $initialize, ['Authorization' => "Bearer {$wrong}"])->assertForbidden();
        $this->app['auth']->forgetGuards();

        $key = $user->createToken('agente', [User::MCP_ABILITY])->plainTextToken;
        $this->postJson('/mcp', $initialize, ['Authorization' => "Bearer {$key}"])
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'Mizarel')
            ->assertSee('Mizarel, la memoria condivisa del team');

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $initialize, ['Authorization' => "Bearer {$key}"])->assertForbidden();
    }
}
