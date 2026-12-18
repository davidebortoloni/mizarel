<?php

namespace Tests\Feature;

use App\Mcp\Servers\MizarelServer;
use App\Mcp\Tools\DocWriteTool;
use App\Mcp\Tools\MemoryAppendTool;
use App\Mcp\Tools\MemoryContextTool;
use App\Mcp\Tools\MemoryWriteTool;
use App\Mcp\Tools\ProjectSaveTool;
use App\Mcp\Tools\TaskListTool;
use App\Mcp\Tools\TaskNoteTool;
use App\Mcp\Tools\TaskReadTool;
use App\Mcp\Tools\TaskSaveTool;
use App\Mcp\Tools\TaskTakeTool;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\Setting;
use App\Models\User;
use App\Services\Memory\MemoryContext;
use App\Services\Tasks\TaskStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Laravel\Mcp\Server\Testing\TestResponse;
use Tests\TestCase;

/** Projects and tasks the way the agents use them: a whole piece of work, from the project to the handover. */
class TaskToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $luca;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->luca = User::factory()->create(['name' => 'Luca Bianchi']);
        $this->anna = User::factory()->create(['name' => 'Anna Verdi', 'email' => 'anna@example.com']);
    }

    private function agent(string $tool, array $arguments = [], ?User $as = null): TestResponse
    {
        return MizarelServer::actingAs($as ?? $this->luca)->tool($tool, $arguments);
    }

    private function project(): void
    {
        $this->agent(ProjectSaveTool::class, ['key' => 'web', 'name' => 'New website', 'description' => 'The site of 2027', 'scope' => 'frontend'])
            ->assertOk()->assertSee('Created: WEB «New website» (memory scope `frontend`): The site of 2027');
    }

    public function test_a_task_goes_from_the_project_to_the_handover(): void
    {
        MemoryEntry::query()->create([
            'scope_id' => Scope::query()->where('key', 'frontend')->value('id'), 'name' => 'safari-dates', 'type' => 'technical',
            'description' => 'Safari does not parse those dates', 'body' => '…', 'author' => 'Anna',
        ]);

        $this->project();
        $this->agent(TaskSaveTool::class, ['project' => 'WEB', 'title' => 'Fix the dates', 'description' => 'See frontend/safari-dates and frontend/missing.', 'status' => 'todo'])
            ->assertOk()->assertSee('Created: WEB-1 «Fix the dates», todo, assigned to nobody, version 1.');

        // Taking it gives everything needed to start.
        $this->agent(TaskTakeTool::class)->assertOk()
            ->assertSee(['Taken.', 'WEB-1 · doing · assigned to Luca Bianchi · version 1', 'memory scope `frontend`', '- frontend/safari-dates [technical]: Safari does not parse those dates', 'task_note'])
            ->assertDontSee('frontend/missing [');
        $this->agent(TaskTakeTool::class, ['task' => 'WEB-1'])->assertOk()->assertSee('already had it');
        $this->agent(TaskTakeTool::class, ['task' => 'WEB-1'], $this->anna)->assertHasErrors(['assigned to Luca Bianchi']);

        $this->agent(TaskNoteTool::class, ['task' => 'web-1', 'text' => 'Done in branch fix-dates, the test on iOS is left.'])
            ->assertOk()->assertSee('Note added to WEB-1.');
        $this->agent(TaskSaveTool::class, ['task' => 'WEB-1', 'status' => 'review', 'assignee' => 'anna@example.com'])
            ->assertOk()->assertSee('Updated: WEB-1 «Fix the dates», review, assigned to Anna Verdi, version 1.');

        // Who continues finds the handover, signed.
        $this->agent(TaskReadTool::class, ['task' => 'WEB-1'], $this->anna)->assertOk()
            ->assertSee(['## Notes', 'agent (Luca Bianchi)', 'the test on iOS is left'])->assertDontSee('## History');
        $this->agent(TaskReadTool::class, ['task' => 'WEB-1', 'history' => true])->assertOk()
            ->assertSee(['## History', 'take (assignee: nobody → Luca Bianchi; status: todo → doing)', 'move (assignee: Luca Bianchi → Anna Verdi; status: doing → review)']);
    }

    public function test_changing_the_text_needs_the_version(): void
    {
        $this->project();
        $this->agent(TaskSaveTool::class, ['project' => 'WEB', 'title' => 'Logo'])->assertOk()->assertSee('backlog');

        $this->agent(TaskSaveTool::class, ['task' => 'WEB-1', 'title' => 'New logo'])->assertHasErrors(['send them back with its version (now 1)']);
        $this->agent(TaskSaveTool::class, ['task' => 'WEB-1', 'title' => 'New logo', 'version' => 1])->assertOk()->assertSee('«New logo», backlog, assigned to nobody, version 2');
        $this->agent(TaskSaveTool::class, ['task' => 'WEB-1', 'title' => 'New logo', 'version' => 2])->assertOk()->assertSee('No changes: WEB-1');
        $this->agent(TaskSaveTool::class, ['title' => 'Nowhere'])->assertHasErrors(['`project` to create one']);
        $this->agent(TaskSaveTool::class, ['project' => 'NOPE', 'title' => 'x'])->assertHasErrors(['project not found: NOPE (the projects: WEB)']);
        $this->agent(TaskSaveTool::class, ['task' => 'WEB-1', 'assignee' => 'nobody in particular'])->assertHasErrors(['who can: Anna Verdi, Luca Bianchi']);
    }

    public function test_the_list_is_the_board_and_filters_by_person(): void
    {
        $this->agent(TaskListTool::class)->assertOk()->assertSee('No projects yet');

        $this->project();
        $this->agent(TaskListTool::class)->assertOk()->assertSee(['# WEB «New website»', '(No tasks.)']);

        foreach ([['A', 'todo', 'me'], ['B', 'todo', 'anna'], ['C', 'done', 'me'], ['D', 'backlog', 'none']] as [$title, $status, $assignee]) {
            $this->agent(TaskSaveTool::class, ['project' => 'WEB', 'title' => "Task {$title}", 'status' => $status, 'assignee' => $assignee])->assertOk();
        }

        $this->agent(TaskSaveTool::class, ['task' => 'WEB-2', 'before' => 'WEB-1'])->assertOk()->assertSee('Updated');

        $this->agent(TaskListTool::class)->assertOk()
            ->assertSee("## todo (2)\n- WEB-2 [Anna Verdi]: Task B\n- WEB-1 [Luca Bianchi]: Task A")
            ->assertSee('## done (1)')->assertDontSee('Task C');
        $this->agent(TaskListTool::class, ['status' => 'done'])->assertOk()->assertSee('Task C');
        $this->agent(TaskListTool::class, ['assignee' => 'me'])->assertOk()->assertSee('Task A')->assertDontSee(['Task B', 'Task D']);
        $this->agent(TaskListTool::class, ['assignee' => 'none'])->assertOk()->assertSee('Task D')->assertDontSee('Task A');
        $this->agent(TaskListTool::class, ['query' => 'nothing like this'])->assertOk()->assertSee('No tasks found.');

        $this->agent(TaskSaveTool::class, ['task' => 'WEB-1', 'archived' => true])->assertOk()->assertSee('archived');
        $this->agent(TaskListTool::class, ['archived' => true])->assertOk()->assertSee('Task A')->assertDontSee('Task B');
        $this->agent(TaskSaveTool::class, ['task' => 'WEB-1', 'archived' => false, 'status' => 'doing'])->assertOk()->assertSee('doing');
    }

    public function test_a_finished_project_is_archived_and_restored(): void
    {
        $this->project();
        $this->agent(ProjectSaveTool::class, ['key' => 'WEB', 'archived' => true])->assertOk()->assertSee('Archived: WEB');
        $this->agent(TaskSaveTool::class, ['project' => 'WEB', 'title' => 'x'])->assertHasErrors(['WEB is archived']);
        $this->agent(ProjectSaveTool::class, ['key' => 'WEB', 'archived' => false, 'name' => 'Website'])->assertOk()->assertSee('Restored, Updated: WEB «Website»');
        $this->agent(ProjectSaveTool::class, ['key' => 'WEB', 'name' => 'Website'])->assertOk()->assertSee('No changes: WEB');
    }

    public function test_a_reader_only_sees_the_tools_that_read(): void
    {
        $this->project();
        $reader = User::factory()->create(['role' => 'reader']);

        MizarelServer::actingAs($reader)->tools()
            ->assertRegistered([TaskListTool::class, TaskReadTool::class])
            ->assertNotRegistered([TaskTakeTool::class, TaskSaveTool::class, TaskNoteTool::class, ProjectSaveTool::class]);

        $this->assertStringNotContainsString('task_take', app(MemoryContext::class)->build(user: $reader));

        // The page that explains how to connect says the numbers the client will show.
        $this->assertSame(['all' => 17, 'read' => 7], MizarelServer::toolCounts());
        $this->actingAs($this->luca, 'web')->get('/connect')->assertInertia(fn (Page $page) => $page->where('tools', ['all' => 17, 'read' => 7]));
    }

    public function test_the_context_starts_with_the_open_tasks_of_the_person_in_a_few_lines(): void
    {
        $this->assertStringNotContainsString('## Projects and tasks', app(MemoryContext::class)->build(user: $this->luca));

        $this->project();
        $store = app(TaskStore::class);
        $store->create('WEB', ['title' => 'Of Anna', 'status' => 'doing', 'assignee' => $this->anna], 'x', null);
        $store->create('WEB', ['title' => 'Someday', 'assignee' => $this->luca], 'x', null);

        foreach (range(1, 10) as $i) {
            $store->create('WEB', ['title' => "To do {$i}", 'status' => 'todo', 'assignee' => $this->luca], 'x', null);
        }

        $store->create('WEB', ['title' => 'In progress', 'status' => 'doing', 'assignee' => $this->luca], 'x', null);

        $this->agent(MemoryContextTool::class)->assertOk()
            ->assertSee(['Write every entry, document, project, task and note in English', 'Projects: WEB «New website»', "Open tasks of Luca Bianchi:\n- WEB-13 (doing): In progress\n- WEB-3 (todo): To do 1", '- …and 3 more'])
            ->assertDontSee(['Of Anna', 'Someday', 'To do 9']);
    }

    public function test_the_fields_to_fill_in_say_the_language_of_the_memory(): void
    {
        $tools = [TaskNoteTool::class, TaskSaveTool::class, ProjectSaveTool::class, MemoryWriteTool::class, MemoryAppendTool::class, DocWriteTool::class];

        foreach (['en' => 'English', 'it' => 'Italian'] as $locale => $language) {
            Setting::put('memory_language', $locale);

            foreach ($tools as $tool) {
                $this->assertStringContainsString("Written in {$language}", json_encode(app($tool)->toArray()), $tool);
            }
        }
    }

    public function test_many_long_notes_do_not_fill_the_conversation(): void
    {
        $this->project();
        $store = app(TaskStore::class);
        $store->create('WEB', ['title' => 'Long'], 'x', null);

        foreach (range(1, 10) as $i) {
            $store->note('WEB-1', "note number {$i}: ".str_repeat('text ', 600), 'x', null);
        }

        $this->agent(TaskReadTool::class, ['task' => 'WEB-1'])->assertOk()->assertSee(['note number 10', '7 older notes left out'])->assertDontSee('note number 7');
    }
}
