# Mizarel

The memory and the work of a development team, shared with its AI agents: entries (`scope/name`), documents, projects and tasks that people use from the web and agents through an MCP server. See README.md for what it does and how to run it.

## Rules for working on this code

- Laravel 13, PHP 8.3+, SQLite. The web interface is Vue 3 through Inertia: the controllers render pages with `Inertia::render('memory/Show', [...])`, the pages live in `resources/js/pages/`, the shared parts in `resources/js/components/` and `resources/js/layouts/AppLayout.vue`, one stylesheet in `resources/css/mizarel.css`. Build with `npm run build` (or `npm run dev` while working).
- Models reach the pages through `App\Support\Present` (plain arrays, ISO dates). Markdown is rendered and escaped on the server (`App\Support\Markdown`), the pages only show it with `v-html`.
- Code, identifiers and comments in English. Every text people read goes through translations, keyed by the English text: `t('…')` in Vue (`resources/js/lib/i18n.js`), `__('…')` in PHP, with the translations in `lang/{it,de,fr,es}.json` (English needs none). Add every new text to all of them; `php artisan mizarel:check-translations` must pass. Texts agents read (MCP tool descriptions and answers, `MemoryContext`) are plain English; the MCP endpoint runs in English, so store errors wrapped in `__()` reach agents in English and people in their language.
- Languages: each person's interface language is `users.locale` (empty: the browser's), set by `App\Http\Middleware\SetLocale`; the one language the memory is written in is the setting `memory_language` (`App\Support\Locales::memory()`), and `MemoryContext` tells agents to write in it.
- All reads and writes of memory go through `App\Services\Memory\MemoryStore`, of documents through `App\Services\Documents\DocumentStore`. Keep their rules: changing an entry or document needs the version that was read (409 otherwise), every change keeps the previous version, things are archived and not deleted.
- Projects and tasks go through `App\Services\Tasks\ProjectStore` and `TaskStore`. A task is `KEY-number` (`WEB-12`); changing title or description needs the version that was read, moving and assigning do not; `take()` gives a task to one person in one transaction; the order in a column is the priority; notes and changes stay in `task_events`. A project is not a scope: it points to one.
- Writes that read first run inside `DB::transaction`: on SQLite it takes the write lock at its start (`App\Database\SQLiteConnection`), so two agents wait for each other.
- The MCP server is `App\Mcp\Servers\MizarelServer` (route in `routes/ai.php`). A tool that writes sets `WRITES = true` in `MizarelTool`, so readers neither see it nor can call it.
- The public demo (demo.mizarel.com) is this same code with `MIZAREL_DEMO=true`: `App\Http\Middleware\DemoMode` lets everyone in as a read-only visitor and refuses every write, `App\Services\DemoSite` makes the invented team again every night. A push to `main` also updates it.
- One branch, `main`: commit and push there. No release branches, no merge scripts, no tags.
- Run `php artisan test` before every commit; page tests use `assertInertia`. Tests get a few example scopes from `Tests\TestCase`.
- Full-text search: SQLite FTS5 tables `memory_entries_fts` and `documents_fts`, kept by triggers (`App\Support\FullText`); LIKE as fallback.
