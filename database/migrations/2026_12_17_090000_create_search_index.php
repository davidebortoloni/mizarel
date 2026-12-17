<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Full-text search on SQLite (FTS5): one index for entries and one for
 * documents, kept in step by triggers, so every write (pages, agents, imports)
 * is searchable at once. Accents are ignored («perche» finds «perché»).
 *
 * On another database nothing is created and the search falls back to LIKE.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ($this->indexes() as $table => [$fts, $columns]) {
            $list = implode(', ', $columns);
            $new = implode(', ', array_map(fn ($c) => "new.{$c}", $columns));
            $old = implode(', ', array_map(fn ($c) => "old.{$c}", $columns));

            DB::statement("CREATE VIRTUAL TABLE {$fts} USING fts5({$list}, content='{$table}', content_rowid='id', tokenize='unicode61 remove_diacritics 2')");
            DB::statement("CREATE TRIGGER {$fts}_ai AFTER INSERT ON {$table} BEGIN INSERT INTO {$fts}(rowid, {$list}) VALUES (new.id, {$new}); END");
            DB::statement("CREATE TRIGGER {$fts}_ad AFTER DELETE ON {$table} BEGIN INSERT INTO {$fts}({$fts}, rowid, {$list}) VALUES ('delete', old.id, {$old}); END");
            DB::statement("CREATE TRIGGER {$fts}_au AFTER UPDATE ON {$table} BEGIN INSERT INTO {$fts}({$fts}, rowid, {$list}) VALUES ('delete', old.id, {$old}); INSERT INTO {$fts}(rowid, {$list}) VALUES (new.id, {$new}); END");
            DB::statement("INSERT INTO {$fts}({$fts}) VALUES ('rebuild')");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ($this->indexes() as [$fts]) {
            foreach (['ai', 'ad', 'au'] as $suffix) {
                DB::statement("DROP TRIGGER IF EXISTS {$fts}_{$suffix}");
            }
            DB::statement("DROP TABLE IF EXISTS {$fts}");
        }
    }

    /** @return array<string, array{0: string, 1: array<int, string>}> */
    private function indexes(): array
    {
        return [
            'memory_entries' => ['memory_entries_fts', ['name', 'description', 'body']],
            'documents' => ['documents_fts', ['slug', 'title', 'description', 'body']],
        ];
    }
};
