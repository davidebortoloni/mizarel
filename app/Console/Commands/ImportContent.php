<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\User;
use App\Services\Documents\DocumentStore;
use App\Services\Memory\MemoryStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Loads entries and documents from a JSON file, through the stores (so the
 * same checks apply). Made for moving knowledge in from elsewhere, and for
 * loading the same content again on another installation.
 *
 * The file:
 *   {"entries": [{"address": "comune/stile-codice", "type": "rule", "description": "…", "body": "…", "always": false, "position": 100}],
 *    "documents": [{"address": "comune/consegne", "title": "…", "description": "…", "body": "Markdown…"},
 *                  {"address": "backend/mappa-tag", "title": "…", "description": "…", "file": "/absolute/path.csv"}]}
 *
 * What already exists is skipped, unless --update: then entries and text
 * documents that differ get a new version. Everything or nothing: one error
 * and the database is left as it was.
 */
#[Signature('mizarel:import {file : il file JSON} {--user= : email di chi firma} {--label= : etichetta dell\'autore, per esempio «trasloco»} {--update : aggiorna quello che esiste già} {--dry-run : controlla senza scrivere}')]
#[Description('Importa voci e documenti da un file JSON')]
class ImportContent extends Command
{
    public function handle(MemoryStore $memory, DocumentStore $documents): int
    {
        $data = json_decode((string) @file_get_contents((string) $this->argument('file')), true);

        if (! is_array($data)) {
            $this->error('File mancante o JSON non valido.');

            return self::FAILURE;
        }

        $user = $this->option('user') ? User::query()->where('email', $this->option('user'))->first() : null;

        if ($this->option('user') && $user === null) {
            $this->error('Utente inesistente: '.$this->option('user'));

            return self::FAILURE;
        }

        $author = $memory->author($this->option('label'), $user);
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        try {
            DB::transaction(function () use ($data, $memory, $documents, $author, $user, &$counts) {
                foreach ($data['entries'] ?? [] as $i => $item) {
                    $this->importEntry($memory, $item, $author, $user, $counts, "voce {$i}");
                }

                foreach ($data['documents'] ?? [] as $i => $item) {
                    $this->importDocument($memory, $documents, $item, $author, $user, $counts, "documento {$i}");
                }

                if ($this->option('dry-run')) {
                    throw new DryRun;
                }
            });
        } catch (DryRun) {
            $this->info('Prova senza scrivere: tutto valido.');
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Creati {$counts['created']}, aggiornati {$counts['updated']}, saltati {$counts['skipped']}.");

        return self::SUCCESS;
    }

    private function importEntry(MemoryStore $memory, array $item, string $author, ?User $user, array &$counts, string $where): void
    {
        $existing = $this->existingEntry($memory, (string) ($item['address'] ?? ''));

        if ($existing !== null && ! $this->option('update')) {
            $counts['skipped']++;

            return;
        }

        $fields = array_intersect_key($item, array_flip(['address', 'type', 'description', 'body', 'always', 'position']));

        try {
            $result = $memory->save([...$fields, 'version' => $existing?->version], $author, $user);
        } catch (HttpException $e) {
            throw new \RuntimeException("{$where} ({$item['address']}): {$e->getMessage()}");
        }

        $counts[$result['created'] ? 'created' : ($result['changed'] ? 'updated' : 'skipped')]++;
    }

    private function importDocument(MemoryStore $memory, DocumentStore $documents, array $item, string $author, ?User $user, array &$counts, string $where): void
    {
        $address = (string) ($item['address'] ?? '');

        try {
            [$scope, $slug] = $memory->address($address);
            $existing = Document::query()->where('scope_id', $scope->id)->where('slug', $slug)->first();

            if ($existing !== null && ! $this->option('update')) {
                $counts['skipped']++;

                return;
            }

            $fields = [...array_intersect_key($item, array_flip(['address', 'title', 'description', 'note'])), 'version' => $existing?->version];

            if (! empty($item['file'])) {
                // A relative path is relative to the JSON file, so a folder with the
                // JSON and its files can be copied to another machine as it is.
                if (! str_starts_with($item['file'], '/')) {
                    $item['file'] = dirname(realpath((string) $this->argument('file'))).'/'.$item['file'];
                }

                if ($existing !== null && $existing->sha256 === @hash_file('sha256', $item['file'])) {
                    $counts['skipped']++;

                    return;
                }

                if (! is_file($item['file'])) {
                    throw new \RuntimeException("file inesistente: {$item['file']}");
                }

                $file = new UploadedFile($item['file'], basename($item['file']), null, null, true);
                $result = $documents->saveFile($fields, $file, $author, $user);
                $counts[$result['created'] ? 'created' : 'updated']++;

                return;
            }

            $result = $documents->saveText([...$fields, 'body' => $item['body'] ?? ''], $author, $user);
            $counts[$result['created'] ? 'created' : ($result['changed'] ? 'updated' : 'skipped')]++;
        } catch (HttpException $e) {
            throw new \RuntimeException("{$where} ({$address}): {$e->getMessage()}");
        }
    }

    private function existingEntry(MemoryStore $memory, string $address): ?MemoryEntry
    {
        try {
            return $memory->find($address);
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 404 && str_starts_with($e->getMessage(), 'voce inesistente')) {
                return null;
            }

            throw new \RuntimeException("{$address}: {$e->getMessage()}");
        }
    }
}

/** Thrown to roll back a dry run. */
final class DryRun extends \Exception {}
