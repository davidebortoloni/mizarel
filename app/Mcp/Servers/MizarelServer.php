<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\DocArchiveTool;
use App\Mcp\Tools\DocReadTool;
use App\Mcp\Tools\DocSearchTool;
use App\Mcp\Tools\DocWriteTool;
use App\Mcp\Tools\MemoryAppendTool;
use App\Mcp\Tools\MemoryArchiveTool;
use App\Mcp\Tools\MemoryContextTool;
use App\Mcp\Tools\MemoryReadTool;
use App\Mcp\Tools\MemorySearchTool;
use App\Mcp\Tools\MemoryWriteTool;
use App\Mcp\Tools\ProjectSaveTool;
use App\Mcp\Tools\ScopeSaveTool;
use App\Mcp\Tools\TaskListTool;
use App\Mcp\Tools\TaskNoteTool;
use App\Mcp\Tools\TaskReadTool;
use App\Mcp\Tools\TaskSaveTool;
use App\Mcp\Tools\TaskTakeTool;
use App\Services\Memory\MemoryContext;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Mizarel as an MCP server (/mcp): the agents of the team (Claude Code,
 * Claude Desktop, Cursor) connect with the personal key made from the
 * «Connect your agent» page.
 *
 * The instructions sent when a client connects are the start of a session: the
 * `always` entries and the index. Clients that use them (Claude) need nothing
 * else; for the others (Cursor) the page gives a rule that makes the agent call
 * `memory_context` first. `boot()` runs at every request, so they are always
 * the current ones, and they know whether this person can write.
 */
#[Name('Mizarel')]
#[Version('1.0.0')]
class MizarelServer extends Server
{
    /** Instructions stay in the client's context for the whole session: the lean context without a scope, smaller than the tool's answer. */
    private const INSTRUCTIONS_BUDGET = 6_000;

    /** All the tools in one page: not every client asks for the second one. */
    public int $defaultPaginationLength = 50;

    private const TOOLS = [
        MemoryContextTool::class,
        MemorySearchTool::class,
        MemoryReadTool::class,
        MemoryWriteTool::class,
        MemoryAppendTool::class,
        MemoryArchiveTool::class,
        DocSearchTool::class,
        DocReadTool::class,
        DocWriteTool::class,
        DocArchiveTool::class,
        ScopeSaveTool::class,
        TaskListTool::class,
        TaskReadTool::class,
        TaskTakeTool::class,
        TaskSaveTool::class,
        TaskNoteTool::class,
        ProjectSaveTool::class,
    ];

    protected array $tools = self::TOOLS;

    /**
     * How many tools a client shows once connected: all of them, or the ones of who can only read.
     *
     * @return array{all: int, read: int}
     */
    public static function toolCounts(): array
    {
        return ['all' => count(self::TOOLS), 'read' => count(array_filter(self::TOOLS, fn (string $tool) => ! $tool::writes()))];
    }

    protected function boot(): void
    {
        $this->instructions = app(MemoryContext::class)->build(self::INSTRUCTIONS_BUDGET, null, auth()->user());
    }
}
