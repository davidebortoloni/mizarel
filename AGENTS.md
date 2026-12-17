# Mizarel

A shared memory for a development team and its AI agents: entries (`scope/name`) and documents that the team's agents read and write through an MCP server. See README.md for what it does and how to run it.

## Rules for working on this code

- Laravel 13, PHP 8.3+, SQLite. The web interface is Vue 3 through Inertia: the controllers render pages with `Inertia::render('memory/Show', [...])`, the pages live in `resources/js/pages/`, the shared parts in `resources/js/components/` and `resources/js/layouts/AppLayout.vue`, one stylesheet in `resources/css/mizarel.css`. Build with `npm run build` (or `npm run dev` while working).
- Models reach the pages through `App\Support\Present` (plain arrays, ISO dates). Markdown is rendered and escaped on the server (`App\Support\Markdown`), the pages only show it with `v-html`.
- Code, identifiers and comments in English; everything users and agents read (pages, tool descriptions, error messages, context text) in Italian.
- All reads and writes of memory go through `App\Services\Memory\MemoryStore`, of documents through `App\Services\Documents\DocumentStore`. Keep their rules: changing an entry or document needs the version that was read (409 otherwise), every change keeps the previous version, things are archived and not deleted.
- The MCP server is `App\Mcp\Servers\MizarelServer` (route in `routes/ai.php`). A tool that writes sets `WRITES = true` in `MizarelTool`, so readers neither see it nor can call it.
- One branch, `main`: commit and push there. No release branches, no merge scripts, no tags.
- Run `php artisan test` before every commit; page tests use `assertInertia`. Tests get a few example scopes from `Tests\TestCase`.
- Full-text search: SQLite FTS5 tables `memory_entries_fts` and `documents_fts`, kept by triggers (`App\Support\FullText`); LIKE as fallback.
