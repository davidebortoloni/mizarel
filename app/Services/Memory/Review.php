<?php

namespace App\Services\Memory;

use App\Models\MemoryEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What keeps a memory written by many from going stale:
 *
 * - STALE ENTRIES: not changed nor confirmed for a while (shorter for `project`
 *   entries, which hold state that changes; longer for the others).
 * - LIKELY DUPLICATES: entries whose names or descriptions share most of their
 *   words. Cheap word sets, no fuzzy matching: a hint for a person, not a verdict.
 */
class Review
{
    /** Words too common to say two entries are alike, in the languages of the interface. */
    private const STOPWORDS = [
        // English
        'the', 'and', 'for', 'with', 'from', 'that', 'this', 'what', 'when', 'where', 'how', 'why', 'are', 'not', 'its', 'our', 'into', 'about', 'after', 'before', 'all', 'can', 'use',
        // Italian
        'che', 'con', 'per', 'del', 'della', 'delle', 'dei', 'degli', 'dal', 'dalla', 'nel', 'nella', 'nei', 'sul', 'sulla', 'una', 'uno', 'gli', 'come', 'non', 'piu', 'più', 'anche', 'quando', 'dove', 'cosa', 'sono', 'alla', 'alle', 'agli',
        // German
        'der', 'die', 'das', 'und', 'mit', 'für', 'von', 'den', 'dem', 'ein', 'eine', 'nicht', 'wie', 'wenn', 'auf', 'aus', 'bei', 'ist', 'sind',
        // French
        'les', 'des', 'une', 'pour', 'avec', 'dans', 'sur', 'par', 'pas', 'qui', 'que', 'est', 'sont', 'comment', 'quand',
        // Spanish
        'los', 'las', 'una', 'para', 'con', 'por', 'del', 'que', 'como', 'cuando', 'donde', 'son', 'est',
    ];

    /** The date that counts: the last change or the last confirmation. */
    public static function lastSeen(MemoryEntry $entry): ?Carbon
    {
        return collect([$entry->updated_at, $entry->reviewed_at])->filter()->max();
    }

    public function isStale(MemoryEntry $entry, ?Carbon $now = null): bool
    {
        $days = config('mizarel.review_after_days');
        $limit = $entry->type === 'project' ? $days['project'] : $days['default'];
        $seen = self::lastSeen($entry);

        return $seen !== null && $seen->lt(($now ?? now())->copy()->subDays($limit));
    }

    /** @return Collection<int, MemoryEntry> the active entries to look at again, oldest first */
    public function stale(): Collection
    {
        return MemoryEntry::query()->active()->with('scope')->get()
            ->filter(fn (MemoryEntry $entry) => $this->isStale($entry))
            ->sortBy(fn (MemoryEntry $entry) => self::lastSeen($entry)?->getTimestamp())
            ->values();
    }

    public function staleCount(): int
    {
        return $this->stale()->count();
    }

    /**
     * Entries that look like the given name and description, most similar first.
     *
     * @return Collection<int, array{entry: MemoryEntry, score: float}>
     */
    public function similarTo(string $name, string $description, ?int $exceptId = null, float $threshold = 0.5, ?int $scopeId = null): Collection
    {
        $nameWords = self::words(str_replace('-', ' ', $name));
        $descriptionWords = self::words($description);

        return MemoryEntry::query()->active()->with('scope')->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->get()
            ->map(fn (MemoryEntry $entry) => ['entry' => $entry, 'score' => max(
                // The same name in two scopes is normal (backend/test-in-locale, media/test-in-locale):
                // names count inside one scope, descriptions everywhere.
                $scopeId === null || $entry->scope_id === $scopeId ? self::jaccard($nameWords, self::words(str_replace('-', ' ', $entry->name))) : 0.0,
                self::jaccard($descriptionWords, self::words($entry->description)),
            )])
            ->filter(fn ($row) => $row['score'] >= $threshold)
            ->sortByDesc('score')
            ->values();
    }

    /** @return Collection<int, array{a: MemoryEntry, b: MemoryEntry, score: float}> pairs of active entries that look alike */
    public function duplicates(float $threshold = 0.6): Collection
    {
        $entries = MemoryEntry::query()->active()->with('scope')->get()->values();
        $words = $entries->map(fn ($e) => [self::words(str_replace('-', ' ', $e->name)), self::words($e->description)]);
        $pairs = collect();

        for ($i = 0; $i < $entries->count(); $i++) {
            for ($j = $i + 1; $j < $entries->count(); $j++) {
                $sameScope = $entries[$i]->scope_id === $entries[$j]->scope_id;
                $score = max($sameScope ? self::jaccard($words[$i][0], $words[$j][0]) : 0.0, self::jaccard($words[$i][1], $words[$j][1]));

                if ($score >= $threshold) {
                    $pairs->push(['a' => $entries[$i], 'b' => $entries[$j], 'score' => $score]);
                }
            }
        }

        return $pairs->sortByDesc('score')->values();
    }

    /** @return array<string, true> */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($text), $matches);

        return array_fill_keys(array_diff($matches[0], self::STOPWORDS), true);
    }

    private static function jaccard(array $a, array $b): float
    {
        if (count($a) < 2 || count($b) < 2) {
            return 0.0;
        }

        $common = count(array_intersect_key($a, $b));

        return $common / (count($a) + count($b) - $common);
    }
}
