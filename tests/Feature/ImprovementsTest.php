<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\MemoryWriteTool;
use App\Models\MemoryEntry;
use App\Models\User;
use App\Services\Memory\MemoryStore;
use App\Services\Memory\Review;
use App\Support\Markdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Ticket links, full-text search, review of stale entries and duplicates, invitations, the map. */
class ImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private User $mario;

    private MemoryStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mario = User::factory()->create(['name' => 'Mario Rossi', 'role' => 'admin']);
        $this->store = app(MemoryStore::class);
    }

    private function entry(string $address, string $description, string $body, string $type = 'technical'): MemoryEntry
    {
        $entry = $this->store->save(compact('address', 'description', 'body', 'type'), 'Mario Rossi', $this->mario)['entry'];
        Markdown::forget();

        return $entry;
    }

    public function test_ticket_numbers_link_to_the_tracker_and_escaped_apostrophes_stay_as_they_are(): void
    {
        config(['mizarel.ticket_url' => 'https://tickets.example.com/issues/{id}']);
        $html = Markdown::render("Vedi #2754 e l'agente, non x#12 né #12.");

        $this->assertStringContainsString('<a class="ticket" href="https://tickets.example.com/issues/2754"', $html);
        $this->assertStringContainsString("l'agente", $html);
        $this->assertStringNotContainsString('issues/039', Markdown::render('Un apostrofo scritto come &#039; resta un apostrofo.'));
        $this->assertStringNotContainsString('issues/12"', $html);
        $this->assertStringNotContainsString('issues/039', $html);
    }

    public function test_full_text_search_finds_words_in_any_order_prefixes_and_ignores_accents(): void
    {
        $this->entry('comune/stile-codice', 'Come si scrive il codice', 'Solo con ./lint.sh, perché il formato lo fa lui.');
        $this->entry('media/ffmpeg', 'Dove sta ffmpeg', 'Sul server video, con il file .env del servizio.');

        $find = fn (string $q) => $this->store->list(['q' => $q])->map->address()->all();

        $this->assertSame(['comune/stile-codice'], $find('codice scrive'));
        $this->assertSame(['comune/stile-codice'], $find('format'));
        $this->assertSame(['comune/stile-codice'], $find('perche'));
        $this->assertSame(['media/ffmpeg'], $find('.env'));
        $this->assertSame([], $find('niente di simile'));
    }

    public function test_stale_entries_can_be_confirmed_without_a_new_version(): void
    {
        $old = $this->entry('comune/stato-orione', 'Stato di Orione', 'Su dev.', 'project');
        $this->entry('comune/stile-codice', 'Come si scrive il codice', 'Solo con ./lint.sh.', 'rule');
        MemoryEntry::query()->whereKey($old->id)->update(['updated_at' => now()->subDays(60)]);

        $this->actingAs($this->mario)->get('/da-rivedere')->assertInertia(fn (Page $page) => $page
            ->component('Review')
            ->has('stale', 1)
            ->where('stale.0.address', 'comune/stato-orione')
            ->where('reviewCount', 1));

        $this->actingAs($this->mario)->from('/da-rivedere')->post('/voci/comune/stato-orione/confermata')->assertRedirect('/da-rivedere');

        $old->refresh();
        $this->assertSame(1, $old->version);
        $this->assertNotNull($old->reviewed_at);
        $this->assertSame(0, app(Review::class)->staleCount());
    }

    public function test_duplicates_are_spotted_and_an_agent_is_warned_when_it_writes_one(): void
    {
        $this->entry('comune/permessi-root-nginx', 'File creati da root che nginx non può riscrivere', 'Cause e rimedi.');
        $this->entry('media/ffmpeg', 'Dove sta ffmpeg sul server video', 'Sul server video.');
        // The same name in two scopes is not a duplicate.
        $this->entry('backend/test-in-locale', 'Come lanciare i test PHPUnit del CMS', 'Con la suite.');
        $this->entry('media/test-in-locale', 'Lanciare la suite di Media senza toccare il database condiviso', 'Con sqlite.');

        MizarelServer::actingAs($this->mario)->tool(MemoryWriteTool::class, [
            'address' => 'backend/file-root-nginx',
            'type' => 'technical',
            'description' => 'File creati da root che nginx non riesce a riscrivere',
            'body' => 'Succede dopo update_app.',
        ])->assertOk()->assertSee(['Creata: backend/file-root-nginx', 'comune/permessi-root-nginx', 'memory_archive']);

        $pairs = app(Review::class)->duplicates();
        $this->assertCount(1, $pairs);
        $this->assertEqualsCanonicalizing(['comune/permessi-root-nginx', 'backend/file-root-nginx'], [$pairs[0]['a']->address(), $pairs[0]['b']->address()]);

        $this->actingAs($this->mario)->get('/voci/comune/permessi-root-nginx')->assertInertia(fn (Page $page) => $page
            ->where('similar.0.address', 'backend/file-root-nginx'));
    }

    public function test_an_invitation_lets_the_person_choose_the_password_once(): void
    {
        $this->actingAs($this->mario)->post('/admin/utenti', ['name' => 'Giulia Verdi', 'email' => 'giulia@example.test', 'role' => 'writer'])
            ->assertRedirect('/admin/utenti')
            ->assertSessionHas('invite', fn ($invite) => str_contains($invite['url'], '/invito/'));

        $url = session('invite')['url'];
        $token = basename($url);
        Auth::logout();

        $this->get("/invito/{$token}")->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('auth/Invite')->where('person.email', 'giulia@example.test'));

        $this->post("/invito/{$token}", ['password' => 'una-password-sua', 'password_confirmation' => 'una-password-sua'])->assertRedirect('/collega');
        $this->assertAuthenticatedAs($giulia = User::query()->where('email', 'giulia@example.test')->first());
        $this->assertNull($giulia->invite_hash);

        Auth::logout();
        $this->get("/invito/{$token}")->assertInertia(fn (Page $page) => $page->where('person', null));
        $this->post('/login', ['email' => 'giulia@example.test', 'password' => 'una-password-sua'])->assertRedirect('/');
    }

    public function test_an_expired_invitation_does_not_work(): void
    {
        $user = User::factory()->create();
        $token = basename($user->invite());
        $user->forceFill(['invite_expires_at' => now()->subMinute()])->save();

        $this->get("/invito/{$token}")->assertInertia(fn (Page $page) => $page->where('person', null));
        $this->post("/invito/{$token}", ['password' => 'una-password-sua', 'password_confirmation' => 'una-password-sua'])->assertSessionHasErrors('token');
        $this->assertGuest();
    }

    public function test_the_map_has_a_node_for_every_entry_and_a_link_for_every_citation(): void
    {
        $this->entry('comune/stile-codice', 'Stile del codice', 'Vedi comune/permessi.');
        $this->entry('comune/permessi', 'Permessi', 'Niente.');

        $this->actingAs($this->mario)->get('/mappa')->assertInertia(fn (Page $page) => $page
            ->component('Map')
            ->has('nodes', 2)
            ->has('links', 1)
            ->where('links.0.source', 'comune/stile-codice')
            ->where('links.0.target', 'comune/permessi'));
    }
}
