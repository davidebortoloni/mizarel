<?php

namespace Tests\Feature;

use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\ProjectStore;
use App\Services\Tasks\TaskStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** The pages of the work: the projects, the board, the task, and who can change them. */
class ProjectPagesTest extends TestCase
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
        app(ProjectStore::class)->save(['key' => 'WEB', 'name' => 'New website', 'description' => 'The site of 2027', 'scope' => 'frontend']);
    }

    private function task(string $title, array $data = []): Task
    {
        return $this->tasks->create('WEB', ['title' => $title, ...$data], 'Mario Rossi', $this->mario);
    }

    public function test_a_project_is_created_changed_and_archived(): void
    {
        $this->actingAs($this->mario)->post('/projects', ['key' => 'app', 'name' => 'App', 'description' => 'The app', 'scope' => 'general'])->assertRedirect('/projects/APP');
        $this->post('/projects', ['key' => 'App', 'name' => 'Other', 'description' => 'x', 'scope' => 'general'])->assertSessionHasErrors('key');
        $this->post('/projects', ['key' => 'a-b', 'name' => 'Other', 'description' => 'x', 'scope' => 'general'])->assertSessionHasErrors('store');
        $this->put('/projects/APP', ['name' => 'Mobile app', 'description' => 'The app', 'scope' => 'backend'])->assertSessionHasNoErrors();
        $this->task('One', ['status' => 'doing']);

        $this->get('/projects')->assertOk()->assertInertia(fn (Page $page) => $page->component('projects/Index')
            ->has('projects', 2)
            ->where('projects.0.name', 'Mobile app')->where('projects.0.scope', 'backend')
            ->where('projects.1.counts.doing', 1)
            ->where('archivedCount', 0));

        $this->post('/projects/APP/archive')->assertSessionHasNoErrors();
        $this->get('/projects')->assertInertia(fn (Page $page) => $page->has('projects', 1)->where('archivedCount', 1));
        $this->get('/projects?archived=1')->assertInertia(fn (Page $page) => $page->has('projects', 1)->where('projects.0.key', 'APP'));
        $this->post('/projects/APP/archive', ['restore' => 1]);
        $this->get('/projects')->assertInertia(fn (Page $page) => $page->has('projects', 2));
    }

    public function test_the_board_has_the_columns_in_order_and_the_last_finished_ones(): void
    {
        $this->task('To do', ['status' => 'todo', 'assignee' => $this->anna]);
        $this->tasks->note('WEB-1', 'A note', 'x', null);

        foreach (range(1, 22) as $i) {
            $this->task("Done {$i}", ['status' => 'done']);
        }

        $this->actingAs($this->mario)->get('/projects/web')->assertOk()->assertInertia(fn (Page $page) => $page->component('projects/Board')
            ->where('statuses', Task::STATUSES)
            ->where('columns.todo.tasks.0.address', 'WEB-1')
            ->where('columns.todo.tasks.0.assignee.name', 'Anna Verdi')
            ->where('columns.todo.tasks.0.notes', 1)
            ->missing('columns.todo.tasks.0.description')
            ->where('columns.backlog.total', 0)
            ->where('columns.done.total', 22)->has('columns.done.tasks', 20)
            ->has('people', 2));

        $this->get('/projects/WEB?done=all')->assertInertia(fn (Page $page) => $page->has('columns.done.tasks', 22));
        $this->get('/projects/NOPE')->assertNotFound();
    }

    public function test_a_task_is_added_moved_assigned_and_changed(): void
    {
        $this->actingAs($this->mario)->post('/projects/WEB/tasks', ['title' => 'A', 'status' => 'todo'])->assertSessionHasNoErrors();
        $this->post('/projects/WEB/tasks', ['title' => 'B', 'status' => 'todo', 'assignee' => $this->anna->id])->assertSessionHasNoErrors();
        $this->post('/projects/WEB/tasks', ['title' => ' '])->assertSessionHasErrors('store');
        $this->assertSame('Mario Rossi', $this->tasks->find('WEB-1')->author);

        $titles = fn () => $this->tasks->list(['status' => 'todo'])->pluck('title')->all();
        $this->put('/tasks/WEB-2', ['status' => 'todo', 'before' => 'WEB-1'])->assertSessionHasNoErrors();
        $this->assertSame(['B', 'A'], $titles());
        $this->put('/tasks/WEB-2', ['status' => 'todo', 'before' => null])->assertSessionHasNoErrors();
        $this->assertSame(['A', 'B'], $titles());

        $this->put('/tasks/WEB-2', ['assignee' => null])->assertSessionHasNoErrors();
        $this->assertNull($this->tasks->find('WEB-2')->assignee_id);
        $this->put('/tasks/WEB-2', ['assignee' => 999])->assertSessionHasErrors('store');

        $this->put('/tasks/WEB-2', ['title' => 'B2', 'description' => 'Text', 'version' => 1])->assertSessionHasNoErrors();
        $this->put('/tasks/WEB-2', ['title' => 'B3', 'description' => '', 'version' => 1])->assertSessionHasErrors('store');
        $this->put('/tasks/WEB-2', ['title' => 'B2', 'description' => '', 'version' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['B2', ''], [$this->tasks->find('WEB-2')->title, $this->tasks->find('WEB-2')->description]);
    }

    public function test_the_page_of_a_task_tells_its_story(): void
    {
        MemoryEntry::query()->create([
            'scope_id' => Scope::query()->where('key', 'frontend')->value('id'), 'name' => 'safari-dates', 'type' => 'technical',
            'description' => 'x', 'body' => 'x', 'author' => 'Anna',
        ]);
        $this->task('Fix the dates', ['description' => 'See **frontend/safari-dates**. <script>alert(1)</script>', 'status' => 'todo']);
        $this->tasks->take($this->anna, 'agent (Anna Verdi)', 'WEB-1');
        $this->actingAs($this->mario)->post('/tasks/WEB-1/notes', ['text' => 'Half *done*.'])->assertSessionHasNoErrors();
        $this->post('/tasks/WEB-1/notes', ['text' => ''])->assertSessionHasErrors('store');

        $this->get('/tasks/web-1')->assertOk()->assertInertia(fn (Page $page) => $page->component('tasks/Show')
            ->where('task.address', 'WEB-1')->where('task.project.key', 'WEB')->where('task.status', 'doing')
            ->where('task.html', fn (string $html) => str_contains($html, '<strong>') && ! str_contains($html, '<script>'))
            ->has('events', 3)
            ->where('events.1.event', 'take')->where('events.1.author.agent', true)->where('events.1.status', ['todo', 'doing'])
            ->where('events.2.html', fn (string $html) => str_contains($html, '<em>done</em>'))
            ->has('cites', 1)->where('cites.0.address', 'frontend/safari-dates'));

        $this->post('/tasks/WEB-1/archive')->assertSessionHasNoErrors();
        $this->put('/tasks/WEB-1', ['status' => 'done'])->assertSessionHasErrors('store');
        $this->post('/tasks/WEB-1/archive', ['restore' => 1]);
        $this->put('/tasks/WEB-1', ['status' => 'done'])->assertSessionHasNoErrors();
        $this->get('/tasks/WEB-99')->assertNotFound();
    }

    public function test_a_reader_looks_and_does_not_touch(): void
    {
        $this->task('A');
        $reader = User::factory()->create(['role' => 'reader']);

        $this->get('/projects')->assertRedirect('/login');
        $this->actingAs($reader);

        foreach (['/projects', '/projects/WEB', '/tasks/WEB-1'] as $page) {
            $this->get($page)->assertOk();
        }

        $this->post('/projects', ['key' => 'X1'])->assertForbidden();
        $this->put('/projects/WEB', ['name' => 'x'])->assertForbidden();
        $this->post('/projects/WEB/archive')->assertForbidden();
        $this->post('/projects/WEB/tasks', ['title' => 'x'])->assertForbidden();
        $this->put('/tasks/WEB-1', ['status' => 'done'])->assertForbidden();
        $this->post('/tasks/WEB-1/notes', ['text' => 'x'])->assertForbidden();
        $this->post('/tasks/WEB-1/archive')->assertForbidden();
    }
}
