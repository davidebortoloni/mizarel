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
use App\Mcp\Tools\ScopeSaveTool;
use App\Services\Memory\MemoryContext;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Mizarel as an MCP server (/mcp): the agents of the team (Claude Code,
 * Claude Desktop, Cursor) connect with the personal key made from the
 * «Collega il tuo agente» page.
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

    protected array $tools = [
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
    ];

    protected function boot(): void
    {
        $this->instructions = app(MemoryContext::class)->build(self::INSTRUCTIONS_BUDGET, null, auth()->user());
    }
}
