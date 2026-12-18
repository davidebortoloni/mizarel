<?php

namespace App\Console\Commands;

use App\Support\Locales;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Every text of the interface is written in English in the code (the t function in
 * the Vue files, the __ helper in PHP): this checks that every language in lang/
 * translates all of them. With --list it prints the texts, one per line, as JSON.
 */
#[Signature('mizarel:check-translations {--list : print the texts to translate as JSON}')]
#[Description('Check that every language translates every text of the interface')]
class CheckTranslations extends Command
{
    public function handle(): int
    {
        $keys = $this->keys();

        if ($this->option('list')) {
            $this->line(json_encode(array_values($keys), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $failed = false;

        foreach (array_keys(Locales::SUPPORTED) as $locale) {
            if ($locale === Locales::DEFAULT) {
                continue;
            }

            $path = lang_path("{$locale}.json");
            $translations = File::exists($path) ? json_decode(File::get($path), true) : null;

            if (! is_array($translations)) {
                $this->error("lang/{$locale}.json is missing or not valid JSON");
                $failed = true;

                continue;
            }

            $missing = array_values(array_filter($keys, fn ($key) => ! isset($translations[$key]) || trim((string) $translations[$key]) === ''));
            $broken = array_values(array_filter($keys, fn ($key) => isset($translations[$key]) && $this->placeholders($key) !== $this->placeholders($translations[$key])));

            foreach ($missing as $key) {
                $this->line("{$locale}: missing «{$key}»");
            }

            foreach ($broken as $key) {
                $this->line("{$locale}: placeholders differ in «{$key}»");
            }

            $failed = $failed || $missing !== [] || $broken !== [];
        }

        if ($failed) {
            $this->error('Some translations are missing.');

            return self::FAILURE;
        }

        $this->info(count($keys).' texts, translated in every language.');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function keys(): array
    {
        $keys = [];

        $files = [
            ...File::allFiles(resource_path('js')),
            ...File::allFiles(app_path()),
        ];

        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            $extension = $file->getExtension();
            $text = $file->getContents();

            $patterns = match ($extension) {
                'vue', 'js' => ["/(?<![\\w.$])t\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", '/(?<![\\w.$])t\\(\\s*"((?:[^"\\\\]|\\\\.)*)"/'],
                'php' => ["/(?<![\\w>:$])__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", '/(?<![\\w>:$])__\\(\\s*"((?:[^"\\\\]|\\\\.)*)"/'],
                default => [],
            };

            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $text, $matches);

                foreach ($matches[1] as $match) {
                    $keys[] = stripcslashes($match);
                }
            }
        }

        // Names of fields the stores translate through a variable, in their error messages.
        array_push($keys, 'description', 'name', 'note', 'text', 'title');

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    /** The :placeholders of a text, sorted: a translation must keep all of them. */
    private function placeholders(string $text): array
    {
        preg_match_all('/:([a-z_]+)/', $text, $matches);
        $names = array_unique($matches[1]);
        sort($names);

        return $names;
    }
}
