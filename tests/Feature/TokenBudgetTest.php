<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\DocSearchTool;
use App\Mcp\Tools\MemoryContextTool;
use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\User;
use App\Services\Memory\MemoryContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** What Mizarel puts in the agents' context stays small, and how much it is gets measured. */
class TokenBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function entry(string $scope, string $name, string $description, bool $always = false, string $body = 'Testo.'): void
    {
        MemoryEntry::query()->create([
            'scope_id' => Scope::query()->where('key', $scope)->value('id'),
            'name' => $name, 'type' => 'technical', 'description' => $description, 'body' => $body,
            'always' => $always, 'author' => 'Paolo', 'version' => 1,
        ]);
    }

    public function test_with_a_scope_the_other_scopes_are_only_counted(): void
    {
        $this->entry('general', 'stile-codice', 'Come si scrive il codice');
        $this->entry('media', 'ffmpeg', 'Dove sta ffmpeg');
        $this->entry('backend', 'lock', 'Il lock dei contenuti');
        $this->entry('backend', 'regola-cms', 'Regola del CMS', always: true, body: 'Testo della regola del CMS');

        MizarelServer::actingAs(User::factory()->create())->tool(MemoryContextTool::class, ['scope' => 'media'])
            ->assertOk()
            ->assertSee(['- media/ffmpeg: Dove sta ffmpeg', '- general/stile-codice: Come si scrive il codice', '## Other scopes', 'Outside this scope: `backend` 2 entries', 'memory_search'])
            ->assertDontSee(['backend/lock', 'Testo della regola del CMS']);
    }

    public function test_without_a_scope_a_big_memory_stays_within_the_budget(): void
    {
        $this->entry('general', 'stile-codice', 'Come si scrive il codice');
        for ($i = 1; $i <= 150; $i++) {
            $this->entry('backend', "voce-{$i}", str_repeat("Una descrizione abbastanza lunga della voce numero {$i} ", 2));
        }

        $text = app(MemoryContext::class)->build(MemoryContext::DEFAULT_BUDGET);

        $this->assertLessThan(MemoryContext::DEFAULT_BUDGET + 500, mb_strlen($text));
        $this->assertStringContainsString('- general/stile-codice: Come si scrive il codice', $text);
        $this->assertStringContainsString('In the other scopes: `backend` 150 entries', $text);
    }

    public function test_doc_search_says_in_which_part_the_text_is(): void
    {
        Document::query()->create([
            'scope_id' => Scope::query()->where('key', 'backend')->value('id'),
            'slug' => 'manuale', 'title' => 'Manuale', 'description' => 'Il manuale lungo', 'kind' => 'text',
            'body' => str_repeat('riempitivo ', 3000).'Il parametro segreto è il timeout del lock. '.str_repeat('altro ', 100),
            'version' => 1, 'author' => 'Paolo',
        ]);

        MizarelServer::actingAs(User::factory()->create())->tool(DocSearchTool::class, ['query' => 'timeout'])
            ->assertOk()
            ->assertSee(['backend/manuale', 'found (part 3 of 3)', 'il timeout del lock']);
    }

    public function test_the_text_given_to_the_agents_is_measured_and_shown_in_activity(): void
    {
        $this->entry('general', 'stile-codice', 'Come si scrive il codice');
        $user = User::factory()->create(['name' => 'Luca Bianchi']);
        $key = $user->createToken('agent', [User::MCP_ABILITY])->plainTextToken;
        $headers = ['Authorization' => "Bearer {$key}"];

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1'],
        ]], $headers)->assertOk();

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => [
            'name' => 'memory_context', 'arguments' => ['scope' => 'general'],
        ]], $headers)->assertOk();

        $rows = DB::table('mcp_usage')->where('user_id', $user->id)->pluck('chars', 'tool');
        $this->assertGreaterThan(500, $rows['(instructions)']);
        $this->assertGreaterThan(500, $rows['memory_context']);

        // 'web': the /mcp requests above left `sanctum` as the default guard of this test app.
        $this->actingAs($user, 'web')->get('/activity')->assertInertia(fn (Page $page) => $page
            ->where('usage.calls', 2)
            ->where('usage.people.0.name', 'Luca Bianchi')
            ->where('usage.people.0.tokens', fn (int $tokens) => $tokens > 300));
    }
}
