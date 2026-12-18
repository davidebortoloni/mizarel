<?php

namespace App\Support;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\MemoryEntry;
use App\Models\MemoryEntryVersion;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Services\Activity;
use App\Services\Documents\RepositoryDocs;
use Illuminate\Support\Carbon;

/**
 * Models as the Vue pages receive them: plain arrays, dates in ISO 8601 (the
 * page says them in the user's language), Markdown already rendered and escaped on the
 * server, so the browser never renders raw text as HTML.
 */
class Present
{
    public static function date(?Carbon $date): ?string
    {
        return $date?->toIso8601String();
    }

    public static function author(string $signature): array
    {
        return [
            'signature' => $signature,
            'name' => Activity::person($signature),
            'agent' => str_starts_with($signature, 'agent'),
        ];
    }

    /** An entry in a list. */
    public static function entry(MemoryEntry $entry, ?string $snippet = null): array
    {
        return [
            'id' => $entry->id,
            'address' => $entry->address(),
            'scope' => $entry->scope->key,
            'scopeName' => $entry->scope->name,
            'name' => $entry->name,
            'type' => $entry->type,
            'description' => $entry->description,
            'always' => $entry->always,
            'position' => $entry->position,
            'version' => $entry->version,
            'archivedAt' => self::date($entry->archived_at),
            'updatedAt' => self::date($entry->updated_at),
            'createdAt' => self::date($entry->created_at),
            'author' => self::author($entry->author),
            'snippet' => $snippet,
        ];
    }

    /** An entry with its text, for the page and the form. */
    public static function entryFull(MemoryEntry $entry): array
    {
        return self::entry($entry) + [
            'body' => $entry->body,
            'html' => Markdown::render($entry->body),
            'length' => mb_strlen($entry->body),
        ];
    }

    /** A previous version of an entry, with what changed in the version after it. */
    public static function entryVersion(MemoryEntryVersion $version, ?array $diff, string $nextDescription): array
    {
        return [
            'version' => $version->version,
            'event' => $version->event,
            'description' => $version->description,
            'descriptionChanged' => $version->description !== $nextDescription,
            'author' => self::author($version->author),
            'writtenAt' => self::date($version->written_at),
            'replacedAt' => self::date($version->replaced_at),
            'replacedBy' => self::author($version->replaced_by),
            'diff' => $diff,
            'html' => $diff === null ? Markdown::render($version->body) : null,
        ];
    }

    public static function document(Document $document, ?string $snippet = null): array
    {
        return [
            'id' => $document->id,
            'address' => $document->address(),
            'scope' => $document->scope->key,
            'scopeName' => $document->scope->name,
            'slug' => $document->slug,
            'title' => $document->title,
            'description' => $document->description,
            'kind' => $document->kind,
            'extension' => $document->kind === 'file' ? strtoupper(pathinfo((string) $document->file_name, PATHINFO_EXTENSION)) : 'MD',
            'fileName' => $document->file_name,
            'size' => $document->size,
            'version' => $document->version,
            'note' => $document->note,
            'archivedAt' => self::date($document->archived_at),
            'updatedAt' => self::date($document->updated_at),
            'author' => self::author($document->author),
            'snippet' => $snippet,
            'downloadUrl' => $document->kind === 'file' ? route('documents.download', [$document->scope->key, $document->slug]) : null,
            'repo' => $document->fromRepository() ? [
                'name' => $document->repo,
                'path' => $document->repo_path,
                'branch' => $document->repo_branch,
                'url' => $document->repoUrl(),
                'updatedAt' => self::date($document->repo_updated_at),
                'nature' => $document->nature,
                'natureLabel' => RepositoryDocs::natureLabel($document->nature),
                'natureLocked' => (bool) $document->nature_locked,
            ] : null,
        ];
    }

    public static function documentFull(Document $document): array
    {
        $view = DocumentView::of($document);

        return self::document($document) + [
            'body' => $document->kind === 'text' ? $document->body : mb_substr($document->body, 0, 80000),
            'bodyTruncated' => $document->kind === 'file' && mb_strlen($document->body) > 80000,
            'html' => match (true) {
                $document->kind === 'text' => Markdown::render($document->body),
                $view === 'markdown' => Markdown::render($document->body),
                default => null,
            },
            'length' => mb_strlen($document->body),
            'view' => $view,
            'language' => $view === 'code' ? DocumentView::language($document) : null,
            'inlineUrl' => in_array($view, ['pdf', 'image'], true) ? route('documents.inline', [$document->scope->key, $document->slug, 'v' => $document->version]) : null,
        ];
    }

    public static function documentVersion(Document $document, DocumentVersion $version): array
    {
        return [
            'version' => $version->version,
            'event' => $version->event,
            'kind' => $version->kind,
            'note' => $version->note,
            'fileName' => $version->file_name,
            'author' => self::author($version->author),
            'writtenAt' => self::date($version->written_at),
            'replacedBy' => self::author($version->replaced_by),
            'downloadUrl' => $version->kind === 'file' && $version->file_path
                ? route('documents.download', [$document->scope->key, $document->slug, 'version' => $version->version])
                : null,
            'html' => $version->kind === 'text' ? Markdown::render($version->body) : null,
        ];
    }

    public static function project(Project $project): array
    {
        return [
            'key' => $project->key,
            'name' => $project->name,
            'description' => $project->description,
            'scope' => $project->scope->key,
            'scopeName' => $project->scope->name,
            'archivedAt' => self::date($project->archived_at),
        ];
    }

    /** A task as a card of the board, or a line of a list. */
    public static function task(Task $task, ?string $snippet = null): array
    {
        return [
            'address' => $task->address(),
            'title' => $task->title,
            'status' => $task->status,
            'assignee' => $task->assignee ? ['id' => $task->assignee->id, 'name' => $task->assignee->name] : null,
            'projectName' => $task->project->name,
            'notes' => (int) $task->notes_count,
            'updatedAt' => self::date($task->updated_at),
            'snippet' => $snippet,
        ];
    }

    /** A task with its text, for its page. */
    public static function taskFull(Task $task): array
    {
        return self::task($task) + [
            'project' => self::project($task->project),
            'description' => $task->description,
            'html' => $task->description !== '' ? Markdown::render($task->description) : '',
            'version' => $task->version,
            'author' => self::author($task->author),
            'createdAt' => self::date($task->created_at),
            'doneAt' => self::date($task->done_at),
            'archivedAt' => self::date($task->archived_at),
        ];
    }

    /** What happened to a task, for the words of the pages (taskEvent in format.js). */
    public static function taskChange(TaskEvent $event): array
    {
        $changes = $event->changes ?? [];

        return [
            'event' => $event->event,
            'status' => $changes['status'] ?? null,
            'assignee' => $changes['assignee'] ?? null,
            'title' => $changes['title'] ?? null,
            'description' => isset($changes['description']),
        ];
    }

    /** A line of the story of a task: a note, or what changed. */
    public static function taskEvent(TaskEvent $event): array
    {
        return self::taskChange($event) + [
            'id' => $event->id,
            'at' => self::date($event->created_at),
            'author' => self::author($event->author),
            'html' => $event->body !== null ? Markdown::render($event->body) : null,
            // Only the text before: the one after is in the next change, or on the page.
            'descriptionBefore' => isset($event->changes['description']) ? Markdown::render((string) $event->changes['description'][0]) : null,
        ];
    }

    /** An event of the activity feed. */
    public static function event(array $event): array
    {
        return [
            ...$event,
            'at' => self::date($event['at']),
            'author' => self::author($event['who']),
        ];
    }
}
