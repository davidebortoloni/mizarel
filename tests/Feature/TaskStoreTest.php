<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Memory\ScopeStore;
use App\Services\Tasks\ProjectStore;
use App\Services\Tasks\TaskStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** The rules of the work: projects, the order of the board, who takes what, history. */
class TaskStoreTest extends TestCase
{
    use RefreshDatabase;

    private ProjectStore $projects;

    private TaskStore $tasks;

    private User $mario;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->projects = app(ProjectStore::class);
        $this->tasks = app(TaskStore::class);
        $this->mario = User::factory()->create(['name' => 'Mario Rossi', 'email' => 'mario@example.com']);
        $this->anna = User::factory()->create(['name' => 'Anna Bianchi', 'email' => 'anna@example.com']);
        $this->projects->save(['key' => 'web', 'name' => 'New website', 'description' => 'The new website', 'scope' => 'frontend']);
    }

    private function task(string $title, array $data = [], string $project = 'WEB'): Task
    {
        return $this->tasks->create($project, ['title' => $title, ...$data], 'Mario Rossi', $this->mario);
    }

    private function change(string $address, array $data): array
    {
        return $this->tasks->update($address, $data, 'Mario Rossi', $this->mario);
    }

    /** The titles of a column, top to bottom. */
    private function column(string $status, string $project = 'WEB'): array
    {
        return $this->tasks->list(['project' => $project, 'status' => $status])->pluck('title')->all();
    }

    private function expectStatus(int $status, callable $callback, string $message = ''): void
    {
        try {
            $callback();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode(), $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail("Expected HTTP {$status}");
    }

    public function test_a_project_has_a_key_and_points_to_a_scope(): void
    {
        $project = $this->projects->find('Web');
        $this->assertSame(['WEB', 'New website', 'frontend'], [$project->key, $project->name, $project->scope->key]);

        // Without a scope it uses the shared one.
        $this->assertSame('general', $this->projects->save(['key' => 'OPS', 'name' => 'Ops', 'description' => 'Servers'])['project']->scope->key);

        // The same key again changes only what is sent.
        $result = $this->projects->save(['key' => 'WEB', 'name' => 'Website 2027']);
        $this->assertFalse($result['created']);
        $this->assertTrue($result['changed']);
        $this->assertSame(['Website 2027', 'The new website', 'frontend'], [$result['project']->name, $result['project']->description, $result['project']->scope->key]);
        $this->assertFalse($this->projects->save(['key' => 'WEB', 'name' => 'Website 2027'])['changed']);

        foreach (['W', '1WEB', 'WEB-1', 'WAYTOOLONGKEY', ''] as $key) {
            $this->expectStatus(422, fn () => $this->projects->save(['key' => $key, 'name' => 'X', 'description' => 'X']), 'invalid project key');
        }

        $this->expectStatus(404, fn () => $this->projects->save(['key' => 'APP', 'name' => 'App', 'description' => 'App', 'scope' => 'nowhere']), 'scope not found');
        $this->expectStatus(422, fn () => $this->projects->save(['key' => 'APP', 'description' => 'App']), 'name required');
        $this->expectStatus(404, fn () => $this->projects->find('APP'), 'the projects: OPS, WEB');
    }

    public function test_the_scope_of_a_project_cannot_be_removed(): void
    {
        $this->expectStatus(409, fn () => app(ScopeStore::class)->remove('frontend'), 'WEB');

        $this->projects->save(['key' => 'WEB', 'scope' => 'general']);
        app(ScopeStore::class)->remove('frontend');
        $this->assertSame('general', $this->projects->find('WEB')->scope->key);
    }

    public function test_tasks_are_numbered_inside_their_project_and_numbers_are_not_reused(): void
    {
        $this->projects->save(['key' => 'APP', 'name' => 'App', 'description' => 'The app']);

        $first = $this->task('Home page');
        $this->assertSame(['WEB-1', 'backlog', 1, ''], [$first->address(), $first->status, $first->version, $first->description]);
        $this->assertSame('WEB-2', $this->task('Footer')->address());
        $this->assertSame('APP-1', $this->task('Login', project: 'app')->address());

        $this->tasks->setArchived('WEB-2', true, 'Mario Rossi', $this->mario);
        $this->assertSame('WEB-3', $this->task('Menu')->address());
        $this->assertSame('Home page', $this->tasks->find(' web-1 ')->title);

        $this->expectStatus(422, fn () => $this->tasks->find('#12'), 'WEB-12');
        $this->expectStatus(404, fn () => $this->tasks->find('WEB-99'), 'task not found: WEB-99');
        $this->expectStatus(422, fn () => $this->task('   '), 'title required');
        $this->expectStatus(422, fn () => $this->task(str_repeat('a', 201)), 'title too long');
        $this->expectStatus(422, fn () => $this->task('X', ['status' => 'urgent']), 'backlog, todo, doing, review, done');

        // What fails does not use a number.
        $this->assertSame('WEB-4', $this->task('Search')->address());
    }

    public function test_title_and_description_need_the_version_that_was_read(): void
    {
        $this->task('Home page', ['description' => 'With the new logo.']);

        $result = $this->change('WEB-1', ['description' => 'With the new logo and the video.', 'version' => 1]);
        $this->assertTrue($result['changed']);
        $this->assertSame(2, $result['task']->version);

        $this->expectStatus(409, fn () => $this->change('WEB-1', ['title' => 'Home', 'version' => 1]), 'now at version 2');
        $this->expectStatus(409, fn () => $this->change('WEB-1', ['title' => 'Home']), 'now 2');
        $this->assertSame('Home page', $this->tasks->find('WEB-1')->title);

        // Moving and assigning need none, and do not invalidate what someone else read.
        $this->change('WEB-1', ['status' => 'todo', 'assignee' => $this->anna]);
        $this->assertSame(2, $this->tasks->find('WEB-1')->version);
        $this->change('WEB-1', ['title' => 'Home', 'version' => 2]);

        // The text before is kept.
        $events = $this->tasks->find('WEB-1')->events;
        $this->assertSame(['create', 'update', 'move', 'update'], $events->pluck('event')->all());
        $this->assertSame('With the new logo.', $events[1]->changes['description'][0]);
        $this->assertSame(['status' => ['backlog', 'todo'], 'assignee' => [null, 'Anna Bianchi']], collect($events[2]->changes)->sortKeysDesc()->all());

        // Sending the same again changes nothing and leaves no trace.
        $this->assertFalse($this->change('WEB-1', ['title' => 'Home', 'status' => 'todo', 'version' => 3])['changed']);
        $this->assertCount(4, $this->tasks->find('WEB-1')->events);
    }

    public function test_the_order_of_a_column_is_kept(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $title) {
            $this->task($title, ['status' => 'todo']);
        }

        $this->assertSame(['A', 'B', 'C', 'D'], $this->column('todo'));

        $this->assertTrue($this->change('WEB-4', ['before' => 'WEB-1'])['changed']);
        $this->assertSame(['D', 'A', 'B', 'C'], $this->column('todo'));

        $this->change('WEB-4', ['before' => null]);
        $this->assertSame(['A', 'B', 'C', 'D'], $this->column('todo'));
        $this->assertFalse($this->change('WEB-4', ['before' => null])['changed']);

        // To another column: at the bottom, or in front of one of its tasks.
        $this->change('WEB-2', ['status' => 'doing']);
        $this->change('WEB-3', ['status' => 'doing', 'before' => 'WEB-2']);
        $this->assertSame(['A', 'D'], $this->column('todo'));
        $this->assertSame(['C', 'B'], $this->column('doing'));

        // In «done» the last one finished is on top.
        $this->change('WEB-2', ['status' => 'done']);
        $this->change('WEB-3', ['status' => 'done']);
        $this->assertSame(['C', 'B'], $this->column('done'));

        $this->expectStatus(422, fn () => $this->change('WEB-1', ['status' => 'review', 'before' => 'WEB-4']), 'not in the same column');
        $this->assertSame('todo', $this->tasks->find('WEB-1')->status);
    }

    public function test_a_task_done_remembers_when_and_forgets_it_if_reopened(): void
    {
        $this->task('A', ['status' => 'doing']);
        $this->change('WEB-1', ['status' => 'done']);
        $this->assertNotNull($this->tasks->find('WEB-1')->done_at);
        $this->change('WEB-1', ['status' => 'review']);
        $this->assertNull($this->tasks->find('WEB-1')->done_at);
    }

    public function test_taking_the_next_task_gives_mine_first_then_the_free_ones_and_never_the_same_twice(): void
    {
        $this->task('In the backlog');
        $this->task('Free, first', ['status' => 'todo']);
        $this->task('Of Anna', ['status' => 'todo', 'assignee' => $this->anna]);
        $this->task('Free, second', ['status' => 'todo']);
        $this->task('Of Mario', ['status' => 'todo', 'assignee' => $this->mario]);

        $take = fn (User $user) => $this->tasks->take($user, "agent ({$user->name})")['task']->title ?? null;

        $this->assertSame('Of Mario', $take($this->mario));
        $this->assertSame('Free, first', $take($this->mario));
        $this->assertSame('Of Anna', $take($this->anna));
        $this->assertSame('Free, second', $take($this->anna));
        $this->assertNull($take($this->mario));
        $this->assertNull($take($this->anna));

        $task = $this->tasks->find('WEB-2');
        $this->assertSame(['doing', $this->mario->id], [$task->status, $task->assignee_id]);
        $this->assertSame(['take', 'agent (Mario Rossi)'], [$task->events->last()->event, $task->events->last()->author]);
        $this->assertSame(['Of Mario', 'Free, first', 'Of Anna', 'Free, second'], $this->column('doing'));
    }

    public function test_taking_stays_in_the_project_asked_and_out_of_the_archived_ones(): void
    {
        $this->projects->save(['key' => 'APP', 'name' => 'App', 'description' => 'The app']);
        $this->task('Web', ['status' => 'todo']);
        $this->task('App', ['status' => 'todo'], 'APP');

        $this->assertSame('App', $this->tasks->take($this->mario, 'x', projectKey: 'app')['task']->title);
        $this->assertNull($this->tasks->take($this->mario, 'x', projectKey: 'app'));

        $this->projects->setArchived('WEB', true);
        $this->assertNull($this->tasks->take($this->mario, 'x'));
        $this->expectStatus(409, fn () => $this->tasks->take($this->mario, 'x', projectKey: 'WEB'), 'WEB is archived');
    }

    public function test_taking_a_task_by_address_respects_who_has_it(): void
    {
        $this->task('Of Anna', ['assignee' => $this->anna]);
        $this->task('Free');
        $this->task('Done', ['status' => 'done']);

        $this->expectStatus(409, fn () => $this->tasks->take($this->mario, 'x', 'WEB-1'), 'assigned to Anna Bianchi');
        $this->expectStatus(409, fn () => $this->tasks->take($this->mario, 'x', 'WEB-3'), 'is done');

        $this->assertTrue($this->tasks->take($this->mario, 'x', 'WEB-2')['changed']);
        $this->assertFalse($this->tasks->take($this->mario, 'x', 'WEB-2')['changed']);
        $this->expectStatus(409, fn () => $this->tasks->take($this->anna, 'x', 'WEB-2'), 'assigned to Mario Rossi');
    }

    public function test_tasks_go_only_to_who_is_active_and_can_write(): void
    {
        $reader = User::factory()->create(['name' => 'Rita Reader', 'role' => 'reader']);
        $gone = User::factory()->create(['name' => 'Gino Gone', 'is_active' => false]);
        $this->task('A');

        foreach ([$reader, $gone] as $person) {
            $this->expectStatus(422, fn () => $this->change('WEB-1', ['assignee' => $person]), 'active account that can write');
            $this->expectStatus(422, fn () => $this->task('B', ['assignee' => $person]), 'active account that can write');
            $this->expectStatus(422, fn () => $this->tasks->take($person, 'x'), 'active account that can write');
        }

        $this->assertTrue($this->tasks->person('ANNA@example.com')->is($this->anna));
        $this->assertTrue($this->tasks->person('mario rossi')->is($this->mario));
        $this->assertTrue($this->tasks->person('anna')->is($this->anna));
        $this->expectStatus(422, fn () => $this->tasks->person('Rita'), 'Anna Bianchi, Mario Rossi');
        $this->expectStatus(422, fn () => $this->tasks->person(''), 'nobody');

        User::factory()->create(['name' => 'Anna Verdi']);
        $this->expectStatus(422, fn () => $this->tasks->person('anna'), 'Anna Bianchi, Anna Verdi');
    }

    public function test_the_open_tasks_of_who_leaves_go_back_to_the_team(): void
    {
        $admin = User::factory()->create(['name' => 'Ada Admin', 'role' => 'admin']);
        $this->task('Doing', ['status' => 'doing', 'assignee' => $this->anna]);
        $this->task('Done', ['status' => 'done', 'assignee' => $this->anna]);
        $this->task('Of Mario', ['status' => 'doing', 'assignee' => $this->mario]);

        // A change that keeps the person at work changes nothing.
        $this->actingAs($admin)->put("/admin/users/{$this->anna->id}", ['role' => 'admin', 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame($this->anna->id, $this->tasks->find('WEB-1')->assignee_id);

        $this->actingAs($admin)->put("/admin/users/{$this->anna->id}", ['role' => 'writer', 'is_active' => false])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put("/admin/users/{$this->mario->id}", ['role' => 'reader', 'is_active' => true])->assertSessionHasNoErrors();

        $task = $this->tasks->find('WEB-1');
        $this->assertNull($task->assignee_id);
        $this->assertSame('doing', $task->status);
        $this->assertSame([['assignee' => ['Anna Bianchi', null]], 'Ada Admin'], [$task->events->last()->changes, $task->events->last()->author]);
        $this->assertSame($this->anna->id, $this->tasks->find('WEB-2')->assignee_id);
        $this->assertNull($this->tasks->find('WEB-3')->assignee_id);
    }

    public function test_notes_stay_in_order_with_who_wrote_them(): void
    {
        $this->task('A');
        $this->tasks->note('WEB-1', "Cause found.\n\nThe cache.", 'agent (Mario Rossi)', $this->mario);
        $this->tasks->note('web-1', 'I continue from here.', 'Anna Bianchi', $this->anna);

        $notes = $this->tasks->find('WEB-1')->events->where('event', 'note')->values();
        $this->assertSame([["Cause found.\n\nThe cache.", 'agent (Mario Rossi)'], ['I continue from here.', 'Anna Bianchi']], $notes->map(fn ($n) => [$n->body, $n->author])->all());
        $this->assertSame(1, $this->tasks->find('WEB-1')->version);
        $this->expectStatus(422, fn () => $this->tasks->note('WEB-1', "  \n ", 'x', $this->mario), 'note required');
    }

    public function test_what_is_archived_can_be_read_but_not_changed(): void
    {
        $this->task('A', ['status' => 'todo']);
        $this->task('B', ['status' => 'todo']);

        $this->assertTrue($this->tasks->setArchived('WEB-1', true, 'x', $this->mario)['changed']);
        $this->assertFalse($this->tasks->setArchived('WEB-1', true, 'x', $this->mario)['changed']);
        $this->assertSame(['B'], $this->column('todo'));
        $this->assertSame(['A'], $this->tasks->list(['project' => 'WEB', 'archived' => true])->pluck('title')->all());
        $this->expectStatus(409, fn () => $this->change('WEB-1', ['status' => 'done']), 'restore it first');
        $this->expectStatus(409, fn () => $this->tasks->note('WEB-1', 'x', 'x', $this->mario), 'restore it first');

        // Restored, it goes to the bottom of its column.
        $this->tasks->setArchived('WEB-1', false, 'x', $this->mario);
        $this->assertSame(['B', 'A'], $this->column('todo'));

        $this->projects->setArchived('WEB', true);
        $this->assertSame('A', $this->tasks->find('WEB-1')->title);
        $this->assertCount(0, $this->tasks->list());
        $this->assertCount(2, $this->tasks->list(['project' => 'WEB']));
        $this->assertCount(0, $this->projects->list());
        $this->expectStatus(409, fn () => $this->task('C'), 'WEB is archived');
        $this->expectStatus(409, fn () => $this->change('WEB-1', ['status' => 'done']), 'WEB is archived');
        $this->expectStatus(409, fn () => $this->projects->save(['key' => 'WEB', 'name' => 'X']), 'WEB is archived');

        $this->projects->setArchived('WEB', false);
        $this->assertSame(2, $this->projects->list()->first()->open_count);
    }

    public function test_the_list_filters(): void
    {
        $this->task('Fix the 100% width', ['status' => 'todo', 'assignee' => $this->anna]);
        $this->task('Logo', ['status' => 'doing', 'description' => 'New colours']);
        $this->task('Idea');

        $titles = fn (array $filters) => $this->tasks->list($filters)->pluck('title')->all();

        // In the order of the board: backlog, todo, doing…
        $this->assertSame(['Idea', 'Fix the 100% width', 'Logo'], $titles([]));
        $this->assertSame(['Fix the 100% width', 'Logo'], $titles(['status' => ['todo', 'doing']]));
        $this->assertSame(['Fix the 100% width'], $titles(['assignee' => $this->anna]));
        $this->assertSame(['Idea', 'Logo'], $titles(['assignee' => 'none']));
        $this->assertSame(['Logo'], $titles(['q' => 'colours']));
        $this->assertSame(['Fix the 100% width'], $titles(['q' => '100%']));
        $this->assertSame([], $titles(['q' => '1_0']));
        $this->assertSame(1, Project::query()->count());
    }
}
