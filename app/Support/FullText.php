<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The full-text search shared by entries and documents (SQLite FTS5, see the
 * migration create_search_index): every word must appear, as a word or the
 * start of one («lin» finds «lint.sh»), results by relevance.
 *
 * Returns false when it cannot help (another database, or a text with no
 * words), so the caller keeps its LIKE search.
 */
class FullText
{
    /** The words of a text as an FTS5 query: «"stile"* AND "codice"*». */
    public static function query(string $text): ?string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $matches);
        $words = array_slice(array_unique($matches[0]), 0, 12);

        return $words === [] ? null : implode(' AND ', array_map(fn ($word) => '"'.$word.'"*', $words));
    }

    /**
     * Narrows $query (on $table) to the rows matching $text, ordered by relevance.
     * Names and titles weigh more than the body.
     */
    public static function apply(Builder $query, string $table, string $text): bool
    {
        $match = self::query($text);

        if ($match === null || DB::getDriverName() !== 'sqlite') {
            return false;
        }

        $fts = "{$table}_fts";
        $weights = $table === 'documents' ? '8.0, 6.0, 3.0, 1.0' : '8.0, 4.0, 1.0';

        $query->join($fts, "{$fts}.rowid", '=', "{$table}.id")
            ->whereRaw("{$fts} MATCH ?", [$match])
            ->reorder()
            ->orderByRaw("bm25({$fts}, {$weights})");

        return true;
    }
}
