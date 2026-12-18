<?php

namespace Tests\Feature;

use App\Models\MemoryEntry;
use App\Models\Task;
use App\Models\User;
use App\Services\DemoSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The public demo: everyone looks around without logging in, nobody changes anything. */
class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    private function demo(): void
    {
        config(['mizarel.demo' => true]);
        $this->artisan('mizarel:demo-reset')->assertSuccessful();
    }

    /** Everything the visitors could have changed, to compare before and after. */
    private function snapshot(): array
    {
        return collect(['users', 'scopes', 'memory_entries', 'memory_entry_versions', 'documents', 'document_versions', 'projects', 'tasks', 'task_events', 'personal_access_tokens', 'settings', 'mcp_usage'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->toJson()])->all();
    }

    public function test_whoever_opens_it_is_in_and_can_only_read(): void
    {
        $this->demo();

        $this->get('/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn (Assert $page) => $page
            ->component('Home')->where('demo', true)
            ->where('stats.agents', 3)
            ->where('auth.user.role', 'reader')->where('auth.user.canWrite', false));

        foreach (['/entries', '/entries/general/how-we-work', '/documents', '/documents/backend/api-v2-proposal', '/activity', '/map', '/review', '/projects', '/projects/APP', '/tasks/APP-4', '/scopes', '/connect', '/search?q=sync'] as $path) {
            $this->get($path)->assertOk();
        }

        foreach (['/entries/new', '/documents/new', '/admin/users'] as $path) {
            $this->get($path)->assertForbidden();
        }

        foreach (['/login', '/account', '/invite/anything'] as $path) {
            $this->get($path)->assertRedirect('/');
        }
    }

    public function test_every_route_that_writes_is_refused(): void
    {
        $this->demo();
        $before = $this->snapshot();
        $tried = 0;

        foreach (Route::getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) as $method) {
                if (! in_array('web', $route->gatherMiddleware(), true) || $route->getName() === 'locale') {
                    continue;
                }

                $path = preg_replace('/\{[^}]+\}/', '1', $route->uri());
                $this->from('/projects')->call($method, $path)->assertStatus(303)->assertRedirect('/projects')->assertSessionHasErrors('demo');
                $this->json($method, $path)->assertForbidden();
                $tried++;
            }
        }

        $this->assertGreaterThan(20, $tried);
        $this->assertSame($before, $this->snapshot());
    }

    /** Also if the visitor were an admin by mistake: the lock does not depend on the role. */
    public function test_the_lock_does_not_depend_on_the_role(): void
    {
        $this->demo();
        User::query()->update(['role' => 'admin']);

        $this->from('/scopes')->post('/scopes', ['key' => 'mine', 'name' => 'Mine'])->assertRedirect('/scopes')->assertSessionHasErrors('demo');
        $this->from('/connect')->post('/connect/key')->assertSessionHasErrors('demo');

        $this->assertDatabaseMissing('scopes', ['key' => 'mine']);
        $this->assertDatabaseMissing('personal_access_tokens', ['abilities' => '["mcp"]']);
        $this->assertDatabaseCount('personal_access_tokens', 3);
    }

    public function test_agents_do_not_get_in_without_a_key(): void
    {
        $this->demo();

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
    }

    public function test_the_language_comes_from_the_link_and_can_be_changed(): void
    {
        $this->demo();

        $this->get('/projects?lang=it')->assertRedirect('/projects')->assertCookie('locale', 'it');
        $this->withCookie('locale', 'it')->get('/projects')->assertInertia(fn (Assert $page) => $page->where('locale', 'it'));
        $this->from('/projects')->post('/locale', ['locale' => 'de'])->assertRedirect('/projects')->assertCookie('locale', 'de');
        $this->get('/projects?lang=xx')->assertOk();
    }

    public function test_the_night_puts_everything_back_and_the_visitor_stays_in(): void
    {
        $this->demo();
        $this->get('/')->assertOk();

        MemoryEntry::query()->first()->update(['description' => 'Changed']);
        $tasks = Task::query()->count();
        $this->artisan('mizarel:demo-reset')->assertSuccessful();

        $this->assertDatabaseMissing('memory_entries', ['description' => 'Changed']);
        $this->assertSame($tasks, Task::query()->count());
        $this->assertSame(4, User::query()->count());
        $this->assertNotNull(DemoSite::visitor());
        $this->assertSame(0, DB::table('memory_entries')->where('author', 'demo')->count() + DB::table('task_events')->where('author', 'demo')->count());
        $this->get('/')->assertOk();
        $this->get('/search?q=idempotent')->assertInertia(fn (Assert $page) => $page->where('q', 'idempotent'));
    }

    public function test_the_reset_never_touches_a_real_installation(): void
    {
        $entries = fn () => MemoryEntry::query()->count();
        User::factory()->create(['email' => 'mario@acme.test']);
        $this->artisan('mizarel:demo')->assertSuccessful();
        $before = $entries();

        $this->artisan('mizarel:demo-reset')->assertFailed();

        config(['mizarel.demo' => true]);
        $this->artisan('mizarel:demo-reset')->assertFailed()->expectsOutputToContain('real people');

        $this->assertSame($before, $entries());
    }

    public function test_without_the_demo_nothing_changes(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login?lang=it')->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertInertia(fn (Assert $page) => $page->where('demo', false));
    }

    public function test_too_many_requests_are_slowed_down(): void
    {
        $this->demo();

        for ($i = 0; $i < 120; $i++) {
            $this->get('/login');
        }

        $this->get('/login')->assertTooManyRequests();
    }
}
