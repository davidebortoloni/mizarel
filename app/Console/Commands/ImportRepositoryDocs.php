<?php

namespace App\Console\Commands;

use App\Services\Documents\RepositoryDocs;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * The second half of the nightly mirror of the repositories' documentation:
 * deploy/repo-docs.sh (root) fetches and exports, this imports (as nginx).
 * With --list it prints, for the script, what to fetch: name, remote, branch.
 */
#[Signature('mizarel:repo-docs {dir? : la cartella esportata da deploy/repo-docs.sh} {--list : stampa i repository da scaricare (nome, indirizzo, branch)} {--filter : legge percorsi dallo stdin e stampa solo quelli da importare}')]
#[Description('Importa la documentazione dei repository esportata da deploy/repo-docs.sh')]
class ImportRepositoryDocs extends Command
{
    public function handle(RepositoryDocs $docs): int
    {
        if ($this->option('list')) {
            foreach ($docs->repositories() as $name => $repo) {
                $this->line("{$name} {$repo['remote']} {$repo['branch']}");
            }

            return self::SUCCESS;
        }

        // Paths on stdin, one per line: only the ones worth downloading come back (the script fetches nothing else).
        if ($this->option('filter')) {
            foreach ($docs->filter(STDIN) as $path) {
                $this->line($path);
            }

            return self::SUCCESS;
        }

        $dir = (string) $this->argument('dir');

        if ($dir === '' || ! is_dir($dir)) {
            $this->error('Serve la cartella esportata da deploy/repo-docs.sh.');

            return self::FAILURE;
        }

        $stats = $docs->import($dir);

        $summary = "Documenti dai repository: {$stats['created']} nuovi, {$stats['updated']} aggiornati, {$stats['unchanged']} uguali, {$stats['archived']} archiviati".($stats['moved'] ? ", {$stats['moved']} spostati di ambito" : '').'.';
        $this->info($summary);

        if ($stats['missing'] !== []) {
            $this->warn('Repository non scaricati stanotte (i loro documenti restano com\'erano): '.implode(', ', $stats['missing']));
        }

        if ($stats['no_scope'] !== []) {
            $this->warn('Repository fermi perché il loro ambito non esiste ancora (va creato in Mizarel): '.implode(', ', $stats['no_scope']));
        }

        if ($stats['skipped'] !== []) {
            $this->warn('Lasciati fuori perché sembrano contenere una password o una chiave: '.implode(', ', $stats['skipped']));
        }

        Log::info($summary, ['missing' => $stats['missing'], 'no_scope' => $stats['no_scope'], 'skipped' => $stats['skipped']]);

        return self::SUCCESS;
    }
}
