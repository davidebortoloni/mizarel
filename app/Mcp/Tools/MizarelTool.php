<?php

namespace App\Mcp\Tools;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\User;
use App\Services\Documents\RepositoryDocs;
use App\Services\Memory\MemoryStore;
use Closure;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * What the Mizarel tools share: the errors of the stores turned into tool
 * errors (the agent reads the reason, «the entry changed in the meantime»,
 * and can act on it), how an author is written, and the role check.
 *
 * A tool that writes sets WRITES: it is not even listed to a reader, and
 * refuses the call if it arrives anyway.
 */
abstract class MizarelTool extends Tool
{
    /** How the agents sign what they write: «agente (Mario Rossi)». */
    protected const AUTHOR_LABEL = 'agente';

    protected const WRITES = false;

    public function __construct(protected readonly MemoryStore $store) {}

    public function shouldRegister(): bool
    {
        if (! static::WRITES) {
            return true;
        }

        $user = auth()->user();

        return $user instanceof User && $user->canWrite();
    }

    protected function safely(Closure $callback): Response
    {
        if (static::WRITES) {
            $user = auth()->user();

            if (! $user instanceof User || ! $user->canWrite()) {
                return Response::error('accesso in sola lettura: questa persona non può scrivere in Mizarel');
            }
        }

        try {
            return $callback();
        } catch (HttpException $e) {
            return Response::error($e->getMessage());
        }
    }

    protected function author(?User $user): string
    {
        return $this->store->author(self::AUTHOR_LABEL, $user);
    }

    /** An entry as the agent reads it: a header line with what is needed to change it, then the body. */
    protected function renderEntry(MemoryEntry $entry): string
    {
        $flags = array_filter([
            $entry->type,
            $entry->always ? 'sempre' : null,
            "versione {$entry->version}",
            $entry->archived_at ? 'ARCHIVIATA il '.$entry->archived_at->timezone('Europe/Rome')->format('d/m/Y') : null,
        ]);

        return $entry->address().' · '.implode(' · ', $flags)."\n"
            ."{$entry->description}\n"
            .'modificata il '.$entry->updated_at?->timezone('Europe/Rome')->format('d/m/Y H:i')." da {$entry->author}\n\n"
            .$entry->body;
    }

    protected function entryLine(MemoryEntry $entry): string
    {
        return '- '.$entry->address()." [{$entry->type}".($entry->always ? ', sempre' : '')."]: {$entry->description}";
    }

    protected function documentLine(Document $document): string
    {
        if ($document->fromRepository()) {
            $when = $document->repo_updated_at?->timezone('Europe/Rome')->format('d/m/Y');
            $what = 'dal repository '.$document->repo.', '.mb_strtolower(RepositoryDocs::natureLabel($document->nature)).($when ? ", {$when}" : '');

            return '- '.$document->address()." ({$what}): {$document->title}";
        }

        $what = $document->kind === 'file' ? "file {$document->file_name}" : 'testo';

        return '- '.$document->address()." ({$what}, versione {$document->version}): {$document->title}. {$document->description}";
    }

    protected function pageUrl(string $route, array $parameters): string
    {
        return route($route, $parameters);
    }
}
