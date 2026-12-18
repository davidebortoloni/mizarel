<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Services\Documents\DocumentStore;
use App\Services\Memory\MemoryStore;
use App\Services\Tasks\TaskStore;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** One search over tasks, entries and documents, with the passage where the words are. */
class SearchController extends Controller
{
    public function __invoke(Request $request, MemoryStore $memory, DocumentStore $documents, TaskStore $tasks): Response|RedirectResponse
    {
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 200));

        // An exact address goes straight to the entry or the document.
        if ($q !== '' && preg_match('/^[a-z0-9-]+\/[a-z0-9-]+$/i', $q)) {
            try {
                $entry = $memory->find($q);

                return redirect()->route('memory.show', [$entry->scope->key, $entry->name]);
            } catch (HttpException) {
                try {
                    $document = $documents->find($q);

                    return redirect()->route('documents.show', [$document->scope->key, $document->slug]);
                } catch (HttpException) {
                    // Not an address: search it as text.
                }
            }
        }

        // And so does the code of a task.
        if (preg_match('/^[a-z][a-z0-9]{1,9}-\d+$/i', $q)) {
            try {
                return redirect()->route('tasks.show', $tasks->find($q)->address());
            } catch (HttpException) {
                // Something else with a number: search it as text.
            }
        }

        return Inertia::render('Search', [
            'q' => $q,
            'tasks' => $q === '' ? [] : $tasks->search($q)->loadCount(['events as notes_count' => fn ($q) => $q->where('event', 'note')])
                ->load(['events' => fn ($query) => $query->where('event', 'note')])
                ->map(fn (Task $task) => Present::task($task, self::snippet($task->description."\n".$task->events->pluck('body')->implode("\n"), $q)))->values(),
            'entries' => $q === '' ? [] : $memory->list(['q' => $q])->map(fn ($entry) => Present::entry($entry, self::snippet($entry->body, $q)))->values(),
            'documents' => $q === '' ? [] : $documents->list(['q' => $q])->map(fn ($document) => Present::document($document, self::snippet($document->body, $q)))->values(),
        ]);
    }

    /**
     * About 200 characters around the first match, escaped, with the matches
     * marked: the whole text searched if it is there, otherwise its single words
     * (the full-text search finds entries with all the words, not the phrase).
     */
    public static function snippet(?string $text, string $q): string
    {
        // Plain text: no Markdown signs (bold, code, headings, tables) in the passage.
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', strip_tags((string) $text));
        $text = trim(preg_replace(['/(\*\*|__|`|^#+\s*|^>\s*|\|)/mu', '/\s+/u'], ['', ' '], $text));

        preg_match_all('/[\p{L}\p{N}]{2,}/u', $q, $words);
        $terms = mb_stripos($text, $q) !== false ? [$q] : array_values(array_unique($words[0]));
        $positions = array_filter(array_map(fn ($term) => mb_stripos($text, $term), $terms), fn ($at) => $at !== false);

        if ($positions === []) {
            return '';
        }

        $start = max(0, min($positions) - 90);
        $piece = e(mb_substr($text, $start, 200));
        $pattern = implode('|', array_map(fn ($term) => preg_quote(e($term), '/'), $terms));
        $marked = preg_replace('/'.$pattern.'/iu', '<mark>$0</mark>', $piece);

        return ($start > 0 ? '…' : '').$marked.($start + 200 < mb_strlen($text) ? '…' : '');
    }
}
