<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\TaskListTool;
use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\User;
use App\Services\Activity;
use App\Services\Tasks\ProjectStore;
use App\Services\Tasks\TaskStore;
use App\Support\Markdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** The tasks in the rest of Mizarel: home, activity, search, links from and to the memory. */
class TasksEverywhereTest extends TestCase
{
    use RefreshDatabase;

    private User $mario;

    private User $anna;

    private TaskStore $tasks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mario = User::factory()->create(['name' => 'Mario Rossi']);
        $this->anna = User::factory()->create(['name' => 'Anna Verdi']);
        $this->tasks = app(TaskStore::class);
        app(ProjectStore::class)->save(['key' => 'WEB', 'name' => 'New website', 'description' => 'The site', 'scope' => 'frontend']);
    }

    private function task(string $title, array $data = []): void
    {
        $this->tasks->create('WEB', ['title' => $title, ...$data], 'Mario Rossi', $this->mario);
    }

    private function entry(string $name, string $body): void
    {
        MemoryEntry::query()->create([
            'scope_id' => Scope::query()->where('key', 'frontend')->value('id'), 'name' => $name, 'type' => 'technical',
            'description' => "About {$name}", 'body' => $body, 'author' => 'Mario Rossi',
        ]);
    }

    public function test_the_home_page_starts_with_my_open_tasks(): void
    {
        $this->actingAs($this->mario)->get('/')->assertInertia(fn (Page $page) => $page->where('tasks.total', 0));

        $this->task('Of Anna', ['status' => 'doing', 'assignee' => $this->anna]);
        $this->task('Finished', ['status' => 'done', 'assignee' => $this->mario]);

        foreach (range(1, 7) as $i) {
            $this->task("To do {$i}", ['status' => 'todo', 'assignee' => $this->mario]);
        }

        $this->task('Now', ['status' => 'doing', 'assignee' => $this->mario]);

        $this->get('/')->assertInertia(fn (Page $page) => $page->where('tasks.total', 8)->has('tasks.items', 6)
            ->where('tasks.items.0.title', 'Now')->where('tasks.items.0.projectName', 'New website')
            ->where('tasks.items.1.title', 'To do 1'));
    }

    public function test_what_happens_to_the_tasks_is_in_the_activity(): void
    {
        $this->entry('build', 'x');
        $this->task('Logo', ['status' => 'todo']);
        $this->travel(1)->minutes();
        $this->tasks->take($this->anna, 'agent (Anna Verdi)', 'WEB-1');

        $this->actingAs($this->mario)->get('/activity')->assertInertia(fn (Page $page) => $page->has('events', 3)
            ->where('events.0.kind', 'task')->where('events.0.address', 'WEB-1')->where('events.0.title', 'Logo')
            ->where('events.0.change.event', 'take')->where('events.0.change.status', ['todo', 'doing'])
            ->where('events.0.author.agent', true));

        $this->assertSame(['changes' => 3, 'people' => 2, 'by_agents' => 1], app(Activity::class)->summary(7));
    }

    public function test_the_search_finds_titles_descriptions_and_notes(): void
    {
        $this->task('Fix the dates', ['description' => 'On Safari they are **wrong**.']);
        $this->task('Dark theme');
        $this->task('Perché il menù salta');
        $this->tasks->note('WEB-2', 'The contrast of the calendar is too low, see the dates.', 'Anna Verdi', $this->anna);

        $found = fn (string $q) => $this->tasks->search($q)->map->address()->all();

        // Every word, in any order, from its start, without accents; a note counts after title and description.
        $this->assertSame(['WEB-1', 'WEB-2'], $found('dates'));
        $this->assertSame(['WEB-1'], $found('safari wrong'));
        $this->assertSame(['WEB-2'], $found('contrast calend'));
        $this->assertSame(['WEB-3'], $found('perche menu'));
        $this->assertSame([], $found('nothing'));

        // The index follows the changes of the text.
        $this->tasks->update('WEB-2', ['title' => 'Night theme', 'version' => 1], 'x', null);
        $this->assertSame([], $found('dark'));
        $this->assertSame(['WEB-2'], $found('night'));
        $this->tasks->update('WEB-2', ['status' => 'done'], 'x', null);
        $this->assertSame(['WEB-2'], $found('night'));

        $this->actingAs($this->mario)->get('/search?q=safari')->assertInertia(fn (Page $page) => $page->has('tasks', 1)
            ->where('tasks.0.snippet', 'On <mark>Safari</mark> they are wrong.'));
        $this->get('/search?q=calendar')->assertInertia(fn (Page $page) => $page
            ->where('tasks.0.snippet', fn (string $snippet) => str_contains($snippet, '<mark>calendar</mark>')));

        // A code goes straight to the task; something that only looks like one is searched.
        $this->get('/search?q=web-2')->assertRedirect('/tasks/WEB-2');
        $this->get('/search?q=utf-8')->assertOk();
        $this->get('/search?q=WEB-99')->assertOk();

        MizarelServer::actingAs($this->mario)->tool(TaskListTool::class, ['query' => 'contrast'])->assertOk()->assertSee('Night theme')->assertDontSee('Fix the dates');
    }

    public function test_codes_of_tasks_become_links_and_only_if_the_task_exists(): void
    {
        $this->task('One');
        $this->task('Two');
        Markdown::forget();

        $html = Markdown::render("See WEB-1, WEB-2. Not WEB-3, UTF-8, XWEB-1, WEB-1-a or web-1.\n\n[WEB-1](https://example.com) and `WEB-2`.");

        $this->assertStringContainsString('<a class="ref" href="'.route('tasks.show', 'WEB-1').'">WEB-1</a>,', $html);
        $this->assertStringContainsString('">WEB-2</a>.', $html);
        $this->assertSame(1, substr_count($html, '/tasks/WEB-1"'));
        $this->assertSame(2, substr_count($html, '/tasks/WEB-2"'));
        $this->assertSame(3, substr_count($html, '/tasks/'));
        $this->assertStringContainsString('<a href="https://example.com">WEB-1</a>', $html);
    }

    public function test_an_entry_and_a_document_show_the_tasks_that_mention_them(): void
    {
        $this->entry('safari-dates', 'x');
        Document::query()->create([
            'scope_id' => Scope::query()->where('key', 'frontend')->value('id'), 'slug' => 'manual', 'title' => 'Manual', 'description' => 'x',
            'kind' => 'text', 'body' => 'x', 'version' => 1, 'author' => 'x',
        ]);
        $this->task('Dates', ['description' => 'See frontend/safari-dates.']);
        $this->task('Other');
        $this->tasks->note('WEB-2', 'The steps are in frontend/manual.', 'x', null);
        $this->tasks->setArchived('WEB-1', false, 'x', null);

        $this->actingAs($this->mario)->get('/entries/frontend/safari-dates')->assertInertia(fn (Page $page) => $page->has('citedBy', 1)
            ->where('citedBy.0.address', 'WEB-1')->where('citedBy.0.kind', 'task'));
        $this->get('/documents/frontend/manual')->assertInertia(fn (Page $page) => $page->has('citedBy', 1)->where('citedBy.0.address', 'WEB-2'));

        $this->tasks->setArchived('WEB-1', true, 'x', null);
        $this->get('/entries/frontend/safari-dates')->assertInertia(fn (Page $page) => $page->has('citedBy', 0));
    }
}
