<?php

namespace Tests\Feature;

use App\Models\MemoryEntry;
use App\Models\User;
use App\Services\Tasks\TaskStore;
use App\Support\Markdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The example data, the first thing who tries Mizarel sees. */
class DemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_an_empty_installation_and_only_an_empty_one(): void
    {
        $this->artisan('mizarel:demo')->assertSuccessful()->expectsOutputToContain('a project with 10 tasks');

        $tasks = app(TaskStore::class)->list(['project' => 'APP']);
        $this->assertCount(10, $tasks);
        $this->assertCount(5, $tasks->groupBy('status'));
        $this->assertTrue($tasks->every(fn ($task) => $task->assignee_id === null));

        // Every address the examples mention exists.
        foreach ($tasks as $task) {
            preg_match_all('#\b(?:general|backend|web|infrastructure)/[a-z0-9-]+#', $task->description, $mentioned);
            $this->assertSame($mentioned[0], Markdown::citedAddresses($task->description));
        }

        $entries = MemoryEntry::query()->count();
        $this->artisan('mizarel:demo')->assertFailed();
        $this->assertSame($entries, MemoryEntry::query()->count());
    }

    public function test_the_tasks_are_shared_among_the_people_there_are(): void
    {
        $me = User::factory()->create(['role' => 'admin']);

        $this->artisan('mizarel:demo')->assertSuccessful();

        $this->assertNotEmpty(app(TaskStore::class)->openOf($me));
        $this->assertNotEmpty(app(TaskStore::class)->list(['assignee' => 'none']));
    }
}
