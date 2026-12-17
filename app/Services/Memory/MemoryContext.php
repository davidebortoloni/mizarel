<?php

namespace App\Services\Memory;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\Scope;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The text an agent receives when it starts working: how Mizarel works, the
 * scopes, the entries marked `always` in full, then the index of the entries
 * and of the documents (address and one line).
 *
 * It is kept lean on purpose: an agent sends it again with every step of a
 * conversation, and most of the team pays for those tokens (Cursor at $20 a
 * month). So, with a scope, the index has the entries and documents of that
 * scope, of its parent or its sub-scopes, and of `comune`; the other scopes
 * are only counted, and are one
 * `memory_search` away. Without a scope everything is listed while it fits,
 * then the other scopes fall back to the counts too.
 *
 * An agent that does not know an entry exists will never read it, so what is
 * left out is always named (how many, and how to find them).
 *
 * The text is in Italian because the entries are, and so is the team.
 */
class MemoryContext
{
    /** About 2.500–3.000 tokens at most. */
    public const DEFAULT_BUDGET = 10_000;

    public function build(int $budget = self::DEFAULT_BUDGET, ?string $scopeKey = null, ?User $user = null): string
    {
        $budget = max(2_000, min($budget, 200_000));
        $scopes = Scope::tree();
        $focus = $scopeKey !== null ? $scopes->firstWhere('key', strtolower(trim($scopeKey))) : null;
        $shared = $scopes->firstWhere('key', Scope::SHARED);

        // Near the focus: the scope itself, its parent (what is true for all its siblings), its sub-scopes, and `comune`.
        $nearIds = $focus === null ? [] : array_values(array_filter([
            $focus->id,
            $focus->parent_id,
            ...$scopes->where('parent_id', $focus->id)->pluck('id')->all(),
        ]));
        $near = fn ($item) => in_array($item->scope_id, $nearIds, true) || $item->scope_id === $shared?->id;
        $order = $scopes->pluck('id')->flip();

        $entries = MemoryEntry::query()
            ->active()
            ->get(['id', 'scope_id', 'name', 'type', 'description', 'always', 'position'])
            ->sortBy(fn (MemoryEntry $entry) => [
                $focus !== null && $entry->scope_id === $focus->id ? 0 : 1,
                $order[$entry->scope_id] ?? 999,
                $entry->position,
                $entry->name,
            ])
            ->values();

        // The documents mirrored from the repositories are many and change by themselves: they are only counted.
        [$mirrored, $documents] = Document::query()->active()->orderByDesc('updated_at')->get(['scope_id', 'slug', 'title', 'repo'])
            ->partition(fn (Document $document) => $document->repo !== null);

        $keyOf = $scopes->pluck('key', 'id');
        $address = fn ($item, string $field = 'name') => ($keyOf[$item->scope_id] ?? '?').'/'.$item->{$field};

        $header = $this->header($scopes, $focus, $user);
        $used = mb_strlen($header) + 200;

        // The `always` entries of this scope and of `comune` in full (all of them without a scope), while they fit.
        $always = $entries->where('always', true)->filter(fn (MemoryEntry $entry) => $focus === null || $near($entry));
        $bodies = MemoryEntry::query()->whereIn('id', $always->pluck('id'))->pluck('body', 'id');
        $full = [];
        $postponed = collect();

        foreach ($always as $entry) {
            $block = '### '.$address($entry)." · {$entry->type}\n".$bodies[$entry->id];

            if ($used + mb_strlen($block) + 2 <= $budget * 0.6) {
                $full[] = $block;
                $used += mb_strlen($block) + 2;
            } else {
                $postponed->push($entry);
            }
        }

        $indexed = $entries->reject(fn (MemoryEntry $entry) => $always->contains('id', $entry->id) && ! $postponed->contains('id', $entry->id));
        $entryLine = fn (MemoryEntry $entry) => '- '.($postponed->contains('id', $entry->id) ? '★ ' : '').$address($entry).": {$entry->description}";
        $documentLine = fn (Document $document) => '- '.$address($document, 'slug').": {$document->title}";

        // Near: listed whatever happens. Far: listed only if everything fits, else counted per scope.
        [$nearEntries, $farEntries] = $focus === null
            ? $indexed->partition(fn ($entry) => $entry->scope_id === $shared?->id || $postponed->contains('id', $entry->id))
            : $indexed->partition(fn ($entry) => $near($entry) || $postponed->contains('id', $entry->id));
        [$nearDocuments, $farDocuments] = $documents->partition($near);

        // The `always` entries that did not fit in full open the index, so they never lose their description.
        $nearEntries = $nearEntries->sortBy(fn ($entry) => $postponed->contains('id', $entry->id) ? 0 : 1)->values();

        $lines = fn (Collection $items, callable $line) => $items->map($line)->values()->all();
        $size = fn (array $lines) => array_sum(array_map(fn ($line) => mb_strlen($line) + 1, $lines));

        $entryIndex = $lines($nearEntries, $entryLine);
        $documentIndex = $lines($nearDocuments, $documentLine);
        $farEntryLines = $lines($farEntries, $entryLine);
        $farDocumentLines = $lines($farDocuments, $documentLine);
        $counted = null;

        if ($focus === null && $used + $size($entryIndex) + $size($documentIndex) + $size($farEntryLines) + $size($farDocumentLines) <= $budget) {
            $entryIndex = [...$entryIndex, ...$farEntryLines];
            $documentIndex = [...$documentIndex, ...$farDocumentLines];
        } else {
            $counted = $this->counts($scopes, $farEntries, $farDocuments, $focus);
            $used += mb_strlen((string) $counted);

            // A scope with many entries: they still fit the budget, the last ones by name only.
            $documentRoom = min($size($documentIndex), 1_500);
            $entryIndex = $this->fit(
                array_map(fn ($line) => ['line' => $line, 'name' => explode(':', substr($line, 2))[0]], $entryIndex),
                $budget - $used - $documentRoom,
            );
            $used += $size($entryIndex);
            $documentIndex = $this->fit(
                array_map(fn ($line) => ['line' => $line, 'name' => explode(':', substr($line, 2))[0]], $documentIndex),
                $budget - $used,
            );
        }

        $parts = [$header];

        if ($full !== []) {
            $parts[] = "## Da sapere sempre\n".implode("\n\n", $full);
        }

        if ($entryIndex !== []) {
            $parts[] = "## Indice delle voci\nSi leggono con `memory_read` quando servono al lavoro".($postponed->isNotEmpty() ? ' (★ = da leggere subito, non sono entrate qui sopra per spazio)' : '').".\n".implode("\n", $entryIndex);
        } elseif ($entries->isEmpty()) {
            $parts[] = '(Ancora nessuna voce.)';
        }

        if ($documentIndex !== []) {
            $parts[] = "## Documenti\nSi leggono con `doc_read`, si cercano con `doc_search`.\n".implode("\n", $documentIndex);
        }

        if ($counted !== null) {
            $parts[] = $counted;
        }

        if ($mirrored->isNotEmpty()) {
            $perScope = $mirrored->groupBy('scope_id')->map->count()->sortDesc()
                ->map(fn (int $n, $scopeId) => '`'.($keyOf[$scopeId] ?? '?')."` {$n}")->implode(', ');
            $parts[] = "## Documenti dai repository\n{$mirrored->count()} documenti presi ogni notte dai repository del team ({$perScope}): si cercano con `doc_search` e si leggono con `doc_read`, che dice da dove vengono e cosa sono (analisi o proposta, guida, resoconto). Si modificano nel repository, non qui.";
        }

        return implode("\n\n", $parts);
    }

    /**
     * Lines with the description while they fit; when they don't all fit, they
     * use at most 60% of the room so the remaining ones can at least be named.
     */
    private function fit(array $rows, int $room): array
    {
        $room = max(0, $room);
        $all = array_sum(array_map(fn ($row) => mb_strlen($row['line']) + 1, $rows));
        $ceiling = $all <= $room ? $room : (int) ($room * 0.6);
        $out = [];
        $size = 0;
        $i = 0;

        for (; $i < count($rows); $i++) {
            if ($size + mb_strlen($rows[$i]['line']) + 1 > $ceiling) {
                break;
            }
            $out[] = $rows[$i]['line'];
            $size += mb_strlen($rows[$i]['line']) + 1;
        }

        if ($i < count($rows)) {
            $names = [];
            $j = $i;

            for (; $j < count($rows); $j++) {
                if ($size + mb_strlen($rows[$j]['name']) + 2 > $room - 120) {
                    break;
                }
                $names[] = $rows[$j]['name'];
                $size += mb_strlen($rows[$j]['name']) + 2;
            }

            if ($names !== []) {
                $out[] = '- altri: '.implode(', ', $names);
            }

            if ($j < count($rows)) {
                $out[] = '- …e altri '.(count($rows) - $j).': si vedono con la ricerca';
            }
        }

        return $out;
    }

    /** The scopes left out of the index, counted: the agent knows they exist and how to reach them. */
    private function counts(Collection $scopes, Collection $entries, Collection $documents, ?Scope $focus): ?string
    {
        $rows = [];

        foreach ($scopes as $scope) {
            $e = $entries->where('scope_id', $scope->id)->count();
            $d = $documents->where('scope_id', $scope->id)->count();

            if ($e + $d > 0) {
                $rows[] = "`{$scope->key}` ".implode(' e ', array_filter([
                    $e ? $e.($e === 1 ? ' voce' : ' voci') : null,
                    $d ? $d.($d === 1 ? ' documento' : ' documenti') : null,
                ]));
            }
        }

        if ($rows === []) {
            return null;
        }

        $why = $focus !== null ? 'Fuori da questo ambito' : 'Negli altri ambiti';

        return "## Altri ambiti\n{$why}: ".implode(', ', $rows).'. Non sono elencati per risparmiare spazio: si trovano con `memory_search` e `doc_search` (anche senza ambito), o con `memory_context` e l\'ambito.';
    }

    private function header(Collection $scopes, ?Scope $focus, ?User $user): string
    {
        $lines = [
            '# Mizarel, la memoria condivisa del team',
            'La memoria comune del team di sviluppo: regole di lavoro, decisioni, stato dei lavori, riferimenti, istruzioni tecniche dei progetti, documenti. La scrivono e la leggono gli agenti di tutti.',
        ];

        if ($user !== null) {
            $lines[] = "Stai lavorando per {$user->name}".($user->canWrite() ? '.' : ', che ha accesso in **sola lettura**: puoi leggere e cercare, non scrivere.');
        }

        $lines = [...$lines,
            '',
            '## Come si usa',
            '- Le voci sono `ambito/nome`. Prima di lavorare a qualcosa cerca (`memory_search`) e leggi (`memory_read`) le voci che c\'entrano. Leggi solo quello che serve: ogni testo letto resta nella conversazione.',
        ];

        if ($user === null || $user->canWrite()) {
            $lines[] = '- **Scrivi da solo, senza chiedere**, quello che serve anche al resto del team: decisioni e correzioni con il perché, stato dei lavori, cause trovate, procedure, trabocchetti. Una voce per fatto. Prima cerca se esiste: se sì aggiornala (`memory_write` con la sua versione) o aggiungi in fondo (`memory_append`), se no creala nell\'ambito giusto (`comune` se vale per tutti; un ambito nuovo si crea con `scope_save`).';
            $lines[] = '- Per i colleghi, in modo neutro, date assolute (16/12/2026). Una voce superata si archivia (`memory_archive`). Testi lunghi nei documenti (`doc_write`).';
        }

        $lines[] = '- Per lo stato delle cose valgono le voci, che il team tiene aggiornate. I documenti sono materiale di lavoro: un\'analisi o una proposta dice cosa si voleva fare, non cosa fa il codice.';
        $lines[] = '- **Mai password, chiavi, token o dati personali dei clienti**: si scrive dove trovarli, non il valore.';
        $lines[] = '- Tipi: `rule` (come si lavora), `project` (decisioni e stato), `reference` (dove trovare cose), `technical` (istruzioni tecniche), `user` (le persone).';
        $lines[] = '';
        $lines[] = '## Ambiti';

        if ($scopes->whereNotNull('parent_id')->isNotEmpty()) {
            $lines[] = 'I sottoambiti stanno sotto il loro padre, che tiene quello che vale per tutti loro: cercando nel padre si trovano anche le loro voci.';
        }

        foreach ($scopes as $scope) {
            $lines[] = ($scope->parent_id ? '  ' : '')."- `{$scope->key}`: {$scope->description}".($focus?->id === $scope->id ? ' **(quello di questa conversazione)**' : '');
        }

        return implode("\n", $lines);
    }
}
