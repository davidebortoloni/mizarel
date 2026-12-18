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
#[Signature('mizarel:repo-docs {dir? : the folder exported by deploy/repo-docs.sh} {--list : print the repositories to fetch (name, remote, branch)} {--filter : read paths from stdin and print only the ones to import}')]
#[Description('Imports the repository documentation exported by deploy/repo-docs.sh')]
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
            $this->error('The folder exported by deploy/repo-docs.sh is required.');

            return self::FAILURE;
        }

        $stats = $docs->import($dir);

        $summary = "Documents from the repositories: {$stats['created']} new, {$stats['updated']} updated, {$stats['unchanged']} unchanged, {$stats['archived']} archived".($stats['moved'] ? ", {$stats['moved']} moved to another scope" : '').'.';
        $this->info($summary);

        if ($stats['missing'] !== []) {
            $this->warn('Repositories not fetched tonight (their documents stay as they were): '.implode(', ', $stats['missing']));
        }

        if ($stats['no_scope'] !== []) {
            $this->warn('Repositories on hold because their scope does not exist yet (create it in Mizarel): '.implode(', ', $stats['no_scope']));
        }

        if ($stats['skipped'] !== []) {
            $this->warn('Left out because they seem to contain a password or a key: '.implode(', ', $stats['skipped']));
        }

        Log::info($summary, ['missing' => $stats['missing'], 'no_scope' => $stats['no_scope'], 'skipped' => $stats['skipped']]);

        return self::SUCCESS;
    }
}
