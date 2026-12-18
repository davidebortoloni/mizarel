# Contributing to Mizarel

Thank you for wanting to help. Bug reports, ideas and pull requests are all welcome.

## Before you start

- **Bugs**: open an issue with what you did, what you expected and what happened instead. Versions of PHP, of the browser and of the MCP client help.
- **Ideas and larger changes**: open an issue first, so we can agree on the approach before you spend time on the code.
- **Security problems**: never in a public issue. See [SECURITY.md](SECURITY.md).

## Contributor License Agreement

Mizarel is released under the AGPL-3.0 and also offered under a commercial license. To keep both possible, every contributor signs the [Contributor License Agreement](CLA.md) once. When you open your first pull request a bot asks you to sign it by writing a comment; it takes a minute and covers all your future contributions.

## Working on the code

```sh
composer install
npm install
cp .env.example .env && php artisan key:generate
php artisan migrate
npm run dev            # the interface, with hot reload
php artisan serve      # the app
php artisan test       # the tests
```

Some rules the code follows (more in [CLAUDE.md](CLAUDE.md), which agents read too):

- Laravel 13, PHP 8.3+, SQLite; the interface is Vue 3 through Inertia.
- All reads and writes of the memory go through `App\Services\Memory\MemoryStore`, of documents through `App\Services\Documents\DocumentStore`. Changing an entry needs the version that was read, every change keeps the previous version, things are archived and not deleted.
- Code, identifiers and comments in English.
- Every text people read goes through translations: `t('…')` in the Vue files, `__('…')` in PHP. The key is the English text itself. Texts that agents read (MCP tool descriptions and answers, the context) are plain English.
- Run `php artisan test` before every commit; page tests use `assertInertia`.

## Translations

The interface speaks English (the source), Italian, German, French and Spanish. The translations are in `lang/<locale>.json`, keyed by the English text, plus `lang/<locale>/validation.php` for the validation messages.

When you add or change a text with `t()` or `__()`, add it to every `lang/*.json` file. `php artisan mizarel:check-translations` lists what is missing (the automatic tests run it too); `php artisan mizarel:check-translations --list` prints every text to translate.

To add a language: copy `lang/it.json` and `lang/it/validation.php`, translate them, and add the language to `App\Support\Locales::SUPPORTED` and `ENGLISH_NAMES`.

## Pull requests

- One topic per pull request, with tests for what changes.
- Keep the style of the code around you.
- The automatic tests (GitHub Actions) must be green.
