<?php

namespace App\Support;

use App\Models\Document;
use App\Models\MemoryEntry;
use App\Models\Project;
use App\Models\Scope;
use Illuminate\Support\Str;

/**
 * Markdown as the pages show it: rendered with raw HTML escaped, and every
 * address of an existing entry or document (`general/code-style`) turned into a
 * link, so entries that cite each other can be followed with a click.
 */
class Markdown
{
    /** @var array<string, string>|null address => url, loaded once per request */
    private static ?array $targets = null;

    /** @var array<string, int>|null project key => number of its last task */
    private static ?array $projects = null;

    public static function render(string $markdown): string
    {
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        return self::linkAddresses($html);
    }

    /** The addresses of entries and documents cited in a text (for "cites" lists). */
    public static function citedAddresses(string $text): array
    {
        $targets = self::targets();

        preg_match_all(self::pattern(), $text, $matches);

        return array_values(array_unique(array_filter($matches[0], fn ($address) => isset($targets[strtolower($address)]))));
    }

    public static function url(string $address): ?string
    {
        return self::targets()[strtolower($address)] ?? null;
    }

    /**
     * Only in text, never inside a tag or an existing link: addresses of entries
     * and documents and codes of tasks become internal links, «#2754» a link to the ticket (mizarel.ticket_url).
     */
    private static function linkAddresses(string $html): string
    {
        $targets = self::targets();
        $ticketUrl = (string) config('mizarel.ticket_url');
        $pattern = $targets !== [] ? self::pattern() : null;

        $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $insideLink = 0;

        foreach ($parts as $i => $part) {
            if ($part === '' || $part[0] === '<') {
                if (preg_match('/^<a[\s>]/i', $part)) {
                    $insideLink++;
                } elseif (preg_match('/^<\/a>/i', $part)) {
                    $insideLink = max(0, $insideLink - 1);
                }

                continue;
            }

            if ($insideLink > 0) {
                continue;
            }

            if ($pattern !== null) {
                $part = preg_replace_callback($pattern, function ($match) use ($targets) {
                    $url = $targets[strtolower($match[0])] ?? null;

                    return $url ? '<a class="ref" href="'.e($url).'">'.$match[0].'</a>' : $match[0];
                }, $part);
            }

            // «WEB-12», when there is such a task: numbers start at 1 and no task is ever deleted.
            if (self::projects() !== []) {
                $part = preg_replace_callback('/(?<![\w\/.-])([A-Z][A-Z0-9]{1,9})-([1-9]\d{0,8})(?![\w-])/', fn ($match) => (int) $match[2] <= (self::projects()[$match[1]] ?? 0)
                    ? '<a class="ref" href="'.e(route('tasks.show', $match[0])).'">'.$match[0].'</a>'
                    : $match[0], $part);
            }

            // «#2754», but not the «&#039;» of an escaped apostrophe nor an anchor like «x#12».
            if ($ticketUrl !== '') {
                $part = preg_replace_callback('/(?<![\w&\/#])#(\d{3,6})\b/', fn ($match) => '<a class="ticket" href="'.e(str_replace('{id}', $match[1], $ticketUrl)).'" target="_blank" rel="noopener" title="'.e(__('Open the ticket')).'">#'.$match[1].'</a>', $part);
            }

            $parts[$i] = $part;
        }

        return implode('', $parts);
    }

    private static function pattern(): string
    {
        $keys = array_map(fn ($key) => preg_quote($key, '/'), Scope::query()->pluck('key')->all() ?: ['general']);

        return '/(?<![\w\/.-])(?:'.implode('|', $keys).')\/[a-z0-9][a-z0-9-]*[a-z0-9](?![\w\/-])/';
    }

    /** @return array<string, string> */
    private static function targets(): array
    {
        if (self::$targets !== null) {
            return self::$targets;
        }

        $keys = Scope::query()->pluck('key', 'id');
        $targets = [];

        foreach (MemoryEntry::query()->get(['scope_id', 'name']) as $entry) {
            $key = $keys[$entry->scope_id] ?? null;
            $key && $targets["{$key}/{$entry->name}"] = route('memory.show', [$key, $entry->name]);
        }

        foreach (Document::query()->get(['scope_id', 'slug']) as $document) {
            $key = $keys[$document->scope_id] ?? null;
            $key && ($targets["{$key}/{$document->slug}"] ??= route('documents.show', [$key, $document->slug]));
        }

        return self::$targets = $targets;
    }

    /** @return array<string, int> */
    private static function projects(): array
    {
        return self::$projects ??= Project::query()->pluck('last_number', 'key')->all();
    }

    /** Tests and long-running processes start from a clean slate. */
    public static function forget(): void
    {
        self::$targets = null;
        self::$projects = null;
    }
}
