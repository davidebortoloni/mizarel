<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The tasks and their notes in the full-text search, like the entries and the
 * documents (see create_search_index): two indexes kept in step by triggers.
 * Moving a task does not touch its index: only its texts do.
 */
return new class extends Migration
{
    private const INDEXES = [
        'tasks' => ['title', 'description'],
        'task_events' => ['body'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach (self::INDEXES as $table => $columns) {
            $fts = "{$table}_fts";
            $list = implode(', ', $columns);
            $new = implode(', ', array_map(fn ($c) => "new.{$c}", $columns));
            $old = implode(', ', array_map(fn ($c) => "old.{$c}", $columns));

            DB::statement("CREATE VIRTUAL TABLE {$fts} USING fts5({$list}, content='{$table}', content_rowid='id', tokenize='unicode61 remove_diacritics 2')");
            DB::statement("CREATE TRIGGER {$fts}_ai AFTER INSERT ON {$table} BEGIN INSERT INTO {$fts}(rowid, {$list}) VALUES (new.id, {$new}); END");
            DB::statement("CREATE TRIGGER {$fts}_ad AFTER DELETE ON {$table} BEGIN INSERT INTO {$fts}({$fts}, rowid, {$list}) VALUES ('delete', old.id, {$old}); END");
            DB::statement("CREATE TRIGGER {$fts}_au AFTER UPDATE OF {$list} ON {$table} BEGIN INSERT INTO {$fts}({$fts}, rowid, {$list}) VALUES ('delete', old.id, {$old}); INSERT INTO {$fts}(rowid, {$list}) VALUES (new.id, {$new}); END");
            DB::statement("INSERT INTO {$fts}({$fts}) VALUES ('rebuild')");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach (array_keys(self::INDEXES) as $table) {
            foreach (['ai', 'ad', 'au'] as $suffix) {
                DB::statement("DROP TRIGGER IF EXISTS {$table}_fts_{$suffix}");
            }
            DB::statement("DROP TABLE IF EXISTS {$table}_fts");
        }
    }
};
