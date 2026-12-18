<?php

namespace App\Mcp\Tools;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\User;
use App\Services\Documents\RepositoryDocs;
use App\Services\Memory\MemoryStore;
use App\Support\Locales;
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
    /** How the agents sign what they write: «agent (Mario Rossi)». */
    protected const AUTHOR_LABEL = 'agent';

    protected const WRITES = false;

    public function __construct(protected readonly MemoryStore $store) {}

    public static function writes(): bool
    {
        return static::WRITES;
    }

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
                return Response::error('read-only access: this person cannot write in Mizarel');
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

    /**
     * «Written in English»: the language of the memory, said in the fields the agent
     * fills in. The rule at the start of the conversation is too far away: agents
     * wrote the notes in the language they were talking in.
     */
    protected function language(): string
    {
        return 'Written in '.Locales::ENGLISH_NAMES[Locales::memory()].', the language of the team\'s memory, whatever language you are talking in.';
    }

    /** An entry as the agent reads it: a header line with what is needed to change it, then the body. */
    protected function renderEntry(MemoryEntry $entry): string
    {
        $flags = array_filter([
            $entry->type,
            $entry->always ? 'always' : null,
            "version {$entry->version}",
            $entry->archived_at ? 'ARCHIVED on '.$entry->archived_at->timezone(config('mizarel.timezone'))->format('Y-m-d') : null,
        ]);

        return $entry->address().' · '.implode(' · ', $flags)."\n"
            ."{$entry->description}\n"
            .'changed on '.$entry->updated_at?->timezone(config('mizarel.timezone'))->format('Y-m-d H:i')." by {$entry->author}\n\n"
            .$entry->body;
    }

    protected function entryLine(MemoryEntry $entry): string
    {
        return '- '.$entry->address()." [{$entry->type}".($entry->always ? ', always' : '')."]: {$entry->description}";
    }

    protected function documentLine(Document $document): string
    {
        if ($document->fromRepository()) {
            $when = $document->repo_updated_at?->timezone(config('mizarel.timezone'))->format('Y-m-d');
            $what = 'from the repository '.$document->repo.', '.mb_strtolower(RepositoryDocs::natureLabel($document->nature)).($when ? ", {$when}" : '');

            return '- '.$document->address()." ({$what}): {$document->title}";
        }

        $what = $document->kind === 'file' ? "file {$document->file_name}" : 'text';

        return '- '.$document->address()." ({$what}, version {$document->version}): {$document->title}. {$document->description}";
    }

    protected function pageUrl(string $route, array $parameters): string
    {
        return route($route, $parameters);
    }
}
