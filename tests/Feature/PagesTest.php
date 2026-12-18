<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Memory\MemoryStore;
use App\Support\LineDiff;
use App\Support\Markdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** The home page, search, activity, links between entries, version diffs and the editor preview. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    private User $mario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mario = User::factory()->create(['name' => 'Mario Rossi']);
        $store = app(MemoryStore::class);

        $store->save(['address' => 'general/stile-codice', 'type' => 'rule', 'description' => 'Come si scrive il codice', 'body' => 'Solo con ./lint.sh. Vedi anche general/permessi.', 'always' => true], 'Mario Rossi', $this->mario);
        $store->save(['address' => 'general/permessi', 'type' => 'technical', 'description' => 'File di root che nginx non riscrive', 'body' => "Riga uno\nRiga due"], 'agent (Mario Rossi)', $this->mario);
        $store->save(['address' => 'general/permessi', 'version' => 1, 'body' => "Riga uno\nRiga due cambiata"], 'agent (Mario Rossi)', $this->mario);
        Markdown::forget();
    }

    public function test_the_home_page_has_stats_always_entries_recent_changes_and_scopes(): void
    {
        $this->actingAs($this->mario)->get('/')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Home')
            ->has('always', 1)
            ->where('always.0.address', 'general/stile-codice')
            ->where('recent.0.event', 'update')
            ->where('recent.0.author.agent', true)
            ->where('recent.0.author.name', 'Mario Rossi')
            ->where('stats.changes', 3)
            ->where('auth.user.name', 'Mario Rossi')
            ->where('navScopes.0.key', 'general')
            ->where('navScopes.0.entries', 2));
    }

    public function test_search_finds_entries_with_the_passage_and_an_address_goes_straight_there(): void
    {
        $this->actingAs($this->mario)->get('/search?q=lint.sh')->assertInertia(fn (Page $page) => $page
            ->component('Search')
            ->has('entries', 1)
            ->where('entries.0.address', 'general/stile-codice')
            ->where('entries.0.snippet', fn ($snippet) => str_contains($snippet, '<mark>lint.sh</mark>')));

        $this->actingAs($this->mario)->get('/search?q=general/permessi')->assertRedirect('/entries/general/permessi');
        $this->actingAs($this->mario)->get('/search?q=niente-di-simile')->assertInertia(fn (Page $page) => $page->has('entries', 0)->has('documents', 0));
    }

    public function test_activity_lists_creations_and_changes_by_people_and_agents(): void
    {
        $this->actingAs($this->mario)->get('/activity')->assertInertia(fn (Page $page) => $page
            ->component('Activity')
            ->has('events', 3)
            ->where('events', fn ($events) => collect($events)->pluck('event')->sort()->values()->all() === ['create', 'create', 'update'])
            ->where('summary.people', 1));
    }

    public function test_addresses_in_the_text_become_links_and_the_cited_entry_knows_who_cites_it(): void
    {
        $this->actingAs($this->mario)->get('/entries/general/stile-codice')->assertInertia(fn (Page $page) => $page
            ->where('entry.html', fn ($html) => str_contains($html, '<a class="ref" href="'.route('memory.show', ['general', 'permessi']).'">general/permessi</a>'))
            ->where('cites.0.address', 'general/permessi'));

        $this->actingAs($this->mario)->get('/entries/general/permessi')->assertInertia(fn (Page $page) => $page
            ->has('citedBy', 1)
            ->where('citedBy.0.address', 'general/stile-codice'));
    }

    public function test_the_history_says_what_changed(): void
    {
        $this->actingAs($this->mario)->get('/entries/general/permessi')->assertInertia(fn (Page $page) => $page
            ->has('history', 1)
            ->where('history.0.version', 1)
            ->where('history.0.diff', fn ($diff) => collect($diff)->contains(fn ($l) => $l['type'] === 'del' && $l['text'] === 'Riga due')
                && collect($diff)->contains(fn ($l) => $l['type'] === 'add' && $l['text'] === 'Riga due cambiata')));
    }

    public function test_line_diff_folds_the_unchanged_lines(): void
    {
        $old = implode("\n", range(1, 20));
        $new = str_replace("\n10\n", "\ndieci\n", $old);

        $this->assertSame([
            ['type' => 'skip', 'text' => '8'],
            ['type' => 'same', 'text' => '9'],
            ['type' => 'del', 'text' => '10'],
            ['type' => 'add', 'text' => 'dieci'],
            ['type' => 'same', 'text' => '11'],
            ['type' => 'skip', 'text' => '9'],
        ], LineDiff::compare($old, $new, 1));
    }

    public function test_the_preview_renders_markdown_for_writers_only(): void
    {
        $this->actingAs($this->mario)->postJson('/preview', ['body' => "**forte** e general/stile-codice\n\n<script>x</script>"])
            ->assertOk()
            ->assertSee('<strong>forte</strong>', false)
            ->assertSee('class="ref"', false)
            ->assertDontSee('<script>x</script>', false);

        $reader = User::factory()->create(['role' => 'reader']);
        $this->actingAs($reader)->postJson('/preview', ['body' => 'x'])->assertForbidden();
    }

    public function test_every_page_renders_its_vue_component_for_an_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $pages = [
            '/' => 'Home', '/entries' => 'memory/Index', '/entries?scope=general' => 'memory/Index', '/entries/new' => 'memory/Form',
            '/entries/general/stile-codice' => 'memory/Show', '/entries/general/stile-codice/edit' => 'memory/Form',
            '/documents' => 'documents/Index', '/documents/new' => 'documents/Form', '/documents/new?mode=file' => 'documents/Form',
            '/search' => 'Search', '/activity' => 'Activity', '/connect' => 'Connect', '/account' => 'Account',
            '/admin/users' => 'admin/Users', '/scopes' => 'Scopes',
        ];

        foreach ($pages as $url => $component) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Page $page) => $page->component($component));
        }

        $this->get('/login')->assertRedirect();
    }
}
