<?php

namespace App\Services\Documents;

use App\Models\Document;
use App\Models\Scope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The documentation of the team's repositories, mirrored into Mizarel so that
 * whoever does not work on a project can still read it (and their agent too).
 *
 * deploy/repo-docs.sh (root, every night) keeps a bare clone of every
 * repository and exports the documentation files of the configured branch:
 *
 *   <dir>/<repo>/branch          the branch actually read
 *   <dir>/<repo>/manifest.tsv    path, blob sha, date of the last commit on the file
 *   <dir>/<repo>/files/<path>    the files
 *
 * This class imports them: a new file becomes a document, a changed one a new
 * version, a file gone from the repository goes to the archive. A repository
 * without a manifest (its fetch failed) is left as it is. The documents are
 * read-only in Mizarel (DocumentStore refuses to change them).
 *
 * Every document gets a nature (analysis, guide, report) from its folder and
 * name, which an admin can correct: the agents read it with the document,
 * so that a proposal is not taken for what the code does (notice()).
 */
class RepositoryDocs
{
    public const AUTHOR = 'repository';

    /** Checked in this order: the first that matches wins. */
    private const NATURE_RULES = [
        'analysis' => '/(^|[\/_.-])(analisi|analysis|proposta|proposal|nota[-_]per|nota[-_]project|piano|plan|brief|idea|ready-for-classify|bozza|draft|rfc|spec|design|evolutiv)/',
        'report' => '/(^|[\/_.-])(incident|incidenti|report|reports|resoconto|audit|postmortem|post-mortem|verifica|recap)/',
        'guide' => '/(^|\/)readme\.|(^|[\/_.-])(developers|users|guida|guide|how-?to|vademecum|playbook|manuale|manual|setup|install|configuration|runbook|core-knowledge)/',
    ];

    /** Values that look like real credentials: such a file is not mirrored. */
    private const SECRETS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        '/\bAKIA[0-9A-Z]{16}\b/',
        '/\bgh[pousr]_[A-Za-z0-9]{30,}/',
        '/\bxox[baprs]-[A-Za-z0-9-]{10,}/',
        // DB_PASSWORD=…, "api_key": "…", token: …: a name that says secret, then a long value with letters and digits.
        '/\b\w*(password|passwd|secret|token|api[_-]?key|access[_-]?key|private[_-]?key)\w*["\']?\s*[:=]\s*["\']?(?![<{$])(?=[A-Za-z0-9\/+_.-]*\d)(?=[A-Za-z0-9\/+_.-]*[A-Za-z])[A-Za-z0-9\/+_.-]{16,}/i',
    ];

    public function __construct(private readonly DocumentStore $documents) {}

    /** @return array<string, array{scope: string, branch: string, remote: string}> */
    public function repositories(): array
    {
        $remote = (string) config('mizarel.repository_docs.remote');

        return collect(config('mizarel.repository_docs.repositories', []))
            ->map(fn (array $repo, string $name) => [...$repo, 'remote' => sprintf($remote, $name)])
            ->all();
    }

    /** Whether a path of a repository is documentation of ours. */
    public function wanted(string $path): bool
    {
        $config = config('mizarel.repository_docs');
        $parts = explode('/', strtolower($path));
        $file = array_pop($parts);

        if (! in_array(pathinfo($file, PATHINFO_EXTENSION), $config['extensions'], true)) {
            return false;
        }

        foreach ($parts as $folder) {
            if (str_starts_with($folder, '.') || in_array($folder, $config['skip_folders'], true)) {
                return false;
            }
        }

        return ! str_starts_with($file, '.') && ! preg_match($config['skip_files'], $file);
    }

    /**
     * For deploy/repo-docs.sh: of the paths read from the stream, one per
     * line, the ones to download and import.
     *
     * @param  resource  $stream
     * @return list<string>
     */
    public function filter($stream): array
    {
        $wanted = [];

        while (($line = fgets($stream)) !== false) {
            $path = rtrim($line, "\r\n");

            if ($path !== '' && $this->wanted($path)) {
                $wanted[] = $path;
            }
        }

        return array_values(array_diff($wanted, $this->twins($wanted)));
    }

    /**
     * The PDF, Word and OpenDocument files that sit next to a Markdown file of
     * the same name (`nota.md` and `nota.pdf`): they are its export, and the
     * agents would read the same text twice. Only the Markdown is mirrored.
     *
     * @param  iterable<string>  $paths
     * @return list<string>
     */
    public function twins(iterable $paths): array
    {
        $byStem = [];

        foreach ($paths as $path) {
            $byStem[strtolower(preg_replace('/\.[a-z0-9]+$/i', '', $path))][] = $path;
        }

        $twins = [];

        foreach ($byStem as $group) {
            $extensions = array_map(fn ($path) => strtolower(pathinfo($path, PATHINFO_EXTENSION)), $group);

            if (array_intersect($extensions, ['md', 'markdown']) === []) {
                continue;
            }

            foreach ($group as $i => $path) {
                if (in_array($extensions[$i], ['pdf', 'docx', 'odt'], true)) {
                    $twins[] = $path;
                }
            }
        }

        return $twins;
    }

    public function nature(string $path): ?string
    {
        $path = strtolower($path);

        foreach (self::NATURE_RULES as $nature => $pattern) {
            if (preg_match($pattern, $path)) {
                return $nature;
            }
        }

        return null;
    }

    public function looksSecret(string $text): bool
    {
        foreach (self::SECRETS as $pattern) {
            if (preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The line an agent reads before a mirrored document: where it comes from,
     * when it last changed, and what it is worth.
     */
    public static function notice(Document $document): string
    {
        $when = $document->repo_updated_at?->timezone('Europe/Rome')->format('d/m/Y');
        $where = "Documento dal repository {$document->repo} (branch {$document->repo_branch}), `{$document->repo_path}`".($when ? ", ultima modifica nel repository il {$when}" : '').'.';

        return $where.' '.match ($document->nature) {
            'analysis' => "È un'analisi o una proposta: dice cosa si voleva fare, non cosa fa il codice. Prima di darlo per fatto, controlla il codice o le voci.",
            'guide' => 'È una guida: spiega come funziona o come si fa, ma può essere rimasta indietro rispetto al codice; nel dubbio controlla.',
            'report' => "È un resoconto di un fatto passato (incidente, verifica, misure) alla data indicata: non descrive com'è oggi.",
            default => 'Non è detto che descriva il codice di oggi: per lo stato delle cose valgono le voci e il codice.',
        };
    }

    public static function natureLabel(?string $nature): string
    {
        return match ($nature) {
            'analysis' => 'Analisi o proposta',
            'guide' => 'Guida',
            'report' => 'Resoconto',
            default => 'Documento',
        };
    }

    /**
     * Imports what deploy/repo-docs.sh exported.
     *
     * @return array{created: int, updated: int, unchanged: int, archived: int, moved: int, skipped: list<string>, repositories: list<string>, missing: list<string>, no_scope: list<string>}
     */
    public function import(string $dir): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'archived' => 0, 'moved' => 0, 'skipped' => [], 'repositories' => [], 'missing' => [], 'no_scope' => []];
        $maxBytes = (int) config('mizarel.repository_docs.max_kb') * 1024;

        foreach ($this->repositories() as $repo => $settings) {
            $base = rtrim($dir, '/')."/{$repo}";

            if (! is_file("{$base}/manifest.tsv")) {
                $stats['missing'][] = $repo;

                continue;
            }

            $scope = Scope::query()->where('key', $settings['scope'])->first();

            // A scope not created yet: the repository waits, its documents stay where they are.
            if ($scope === null) {
                $stats['no_scope'][] = "{$repo} → {$settings['scope']}";

                continue;
            }

            $stats['repositories'][] = $repo;
            $branch = trim((string) @file_get_contents("{$base}/branch")) ?: $settings['branch'];
            $seen = [];
            $lines = file("{$base}/manifest.tsv", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $twins = array_flip($this->twins(array_map(fn ($line) => explode("\t", $line)[0], $lines)));

            foreach ($lines as $line) {
                [$path, $blob, $date] = array_pad(explode("\t", $line), 3, '');
                $file = "{$base}/files/{$path}";

                if ($path === '' || str_contains($path, '..') || isset($twins[$path]) || ! $this->wanted($path) || ! is_file($file)) {
                    continue;
                }

                if (filesize($file) === 0 || filesize($file) > $maxBytes) {
                    continue;
                }

                if ($this->looksSecret((string) file_get_contents($file))) {
                    $stats['skipped'][] = "{$repo}/{$path}";

                    continue;
                }

                $seen[] = $path;
                $document = Document::query()->where('repo', $repo)->where('repo_path', $path)->first();

                // The repository now goes to another scope: its documents follow, with a free name there.
                if ($document !== null && $document->scope_id !== $scope->id) {
                    $document->update([
                        'scope_id' => $scope->id,
                        'slug' => Document::query()->where('scope_id', $scope->id)->where('slug', $document->slug)->exists()
                            ? $this->slug($scope, $repo, $path)
                            : $document->slug,
                    ]);
                    $stats['moved']++;
                }

                if ($document !== null && $document->repo_blob === $blob && $document->archived_at === null) {
                    $stats['unchanged']++;

                    continue;
                }

                $this->documents->mirror($document, [
                    'scope_id' => $document?->scope_id ?? $scope->id,
                    'slug' => $document?->slug ?? $this->slug($scope, $repo, $path),
                    'title' => $this->title($repo, $path, (string) file_get_contents($file)),
                    'description' => mb_substr("Dal repository {$repo}: {$path}", 0, 300),
                    'repo' => $repo,
                    'repo_path' => $path,
                    'repo_branch' => $branch,
                    'repo_blob' => $blob,
                    'repo_updated_at' => $date !== '' ? Carbon::parse($date) : null,
                    'nature' => $this->nature($path),
                ], $file, self::AUTHOR." {$repo}");

                $document === null ? $stats['created']++ : $stats['updated']++;
            }

            Document::query()->where('repo', $repo)->whereNull('archived_at')->whereNotIn('repo_path', $seen ?: [''])->get()
                ->each(function (Document $gone) use ($repo, &$stats) {
                    $this->documents->mirrorGone($gone, self::AUTHOR." {$repo}");
                    $stats['archived']++;
                });
        }

        return $stats;
    }

    /** `backend/docs/analisi-autosave.md` → `backend-docs-analisi-autosave`, free in that scope. */
    private function slug(Scope $scope, string $repo, string $path): string
    {
        $base = mb_substr(Str::slug($repo.' '.str_replace('/', ' ', preg_replace('/\.[a-z]+$/i', '', $path))), 0, 76) ?: $repo;
        $slug = $base;

        for ($i = 2; Document::query()->where('scope_id', $scope->id)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** The first Markdown heading, or the file name made readable (a README is named after its repository and folder). */
    private function title(string $repo, string $path, string $content): string
    {
        if (preg_match('/^\s*#\s+(.+?)\s*#*\s*$/m', mb_substr($content, 0, 4000), $m)) {
            $heading = trim(strip_tags($m[1]), " \t*_`");

            if ($heading !== '') {
                return mb_substr($heading, 0, 200);
            }
        }

        $name = preg_replace('/\.[a-z]+$/i', '', basename($path));

        if (strtolower($name) === 'readme') {
            return mb_substr(trim("README di {$repo} ".(dirname($path) === '.' ? '' : dirname($path))), 0, 200);
        }

        return mb_substr(Str::ucfirst(trim(preg_replace('/[-_]+/', ' ', $name))), 0, 200) ?: $name;
    }
}
