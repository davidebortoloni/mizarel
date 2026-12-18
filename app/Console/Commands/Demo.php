<?php

namespace App\Console\Commands;

use App\Models\MemoryEntry;
use App\Services\Documents\DocumentStore;
use App\Services\Memory\MemoryStore;
use App\Services\Memory\ScopeStore;
use App\Services\Tasks\ProjectStore;
use App\Services\Tasks\TaskStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Fills an empty installation with the memory and a project of an imaginary
 * team, in English, to see what Mizarel looks like before writing your own.
 * It refuses to run if there are entries already.
 */
#[Signature('mizarel:demo {--force : add the examples even if there are entries already}')]
#[Description('Fill an empty Mizarel with example scopes, entries, documents and a project')]
class Demo extends Command
{
    private const AUTHOR = 'demo';

    public function handle(ScopeStore $scopes, MemoryStore $memory, DocumentStore $documents, ProjectStore $projects, TaskStore $tasks): int
    {
        if (MemoryEntry::query()->exists() && ! $this->option('force')) {
            $this->error('There are entries already: the examples are meant for an empty Mizarel (use --force to add them anyway).');

            return self::FAILURE;
        }

        foreach ([
            ['key' => 'backend', 'name' => 'Backend', 'description' => 'The API and the jobs behind the app.', 'position' => 20],
            ['key' => 'web', 'name' => 'Web app', 'description' => 'The Vue front end customers use.', 'position' => 30],
            ['key' => 'infrastructure', 'name' => 'Infrastructure', 'description' => 'Servers, deploys, backups and monitoring.', 'position' => 40],
        ] as $scope) {
            $scopes->save($scope);
        }

        $entries = [
            ['general/how-we-work', 'rule', 'How the team works: branches, reviews, releases', true, <<<'MD'
- One branch per change, opened from `main`; small pull requests, reviewed by one colleague.
- `main` is always deployable: the pipeline deploys it to staging, a release tag sends it to production.
- Every commit names the ticket: `#1234 Fix the invoice totals`.
- Write down in Mizarel what the next person would need: the cause of a bug, a decision, a pitfall.
MD],
            ['general/environments', 'reference', 'Where staging and production live, and how to reach them', true, <<<'MD'
| Environment | Address | Deploys |
|---|---|---|
| Staging | https://staging.example.com | every push to `main` |
| Production | https://app.example.com | release tags `v*` |

Access to the servers is described in infrastructure/server-access. The passwords are in the team's password manager, never here.
MD],
            ['general/glossary', 'reference', 'Words the team uses and what they mean', false, <<<'MD'
- **Workspace**: one customer company, with its own users and data.
- **Seat**: a paid user of a workspace.
- **Sync**: the nightly job that imports orders from the shop (backend/order-sync).
MD],
            ['backend/order-sync', 'technical', 'The nightly order sync: how it works and how to rerun it', false, <<<'MD'
The job `orders:sync` runs at 02:00 and imports the orders of the last 48 hours from the shop API, page by page.

To rerun it for a day: `php artisan orders:sync --from=2026-12-01 --to=2026-12-02`. It is idempotent: orders already imported are updated, not duplicated.

If it fails with a 429, the shop is rate limiting: wait an hour, the job retries by itself at 06:00. See also general/environments.
MD],
            ['backend/decision-postgres-json', 'project', 'Why order details are stored as JSON in Postgres', false, <<<'MD'
Decided on 2026-10-14 by the backend team: the order details coming from the shop change shape every few months, so they are kept as JSON (`orders.details`, jsonb) and only the fields we filter on are real columns. Migrating a column every time the shop changes cost us two incidents in 2026.
MD],
            ['web/release-checklist', 'rule', 'What to check before tagging a release of the web app', false, <<<'MD'
1. The pipeline is green on `main`.
2. The changelog has a line for every customer-visible change.
3. New texts are translated in every language (the build fails otherwise).
4. Tag `vX.Y.Z` and watch the deploy in the pipeline.
MD],
            ['web/pitfall-safari-dates', 'technical', 'Safari does not parse «2026-12-01 10:00» as a date', false, <<<'MD'
Safari returns `Invalid Date` for `new Date('2026-12-01 10:00')`. Always pass ISO strings with the `T`: `2026-12-01T10:00:00Z`. The API already returns them that way; the bug was in the date picker (#2754).
MD],
            ['infrastructure/server-access', 'reference', 'How to get access to the servers', false, <<<'MD'
Ask an admin to add your SSH key to the `deploy` group. Connect through the bastion: `ssh -J bastion.example.com app-1`. The keys of third-party services are in the password manager, folder «Infrastructure».
MD],
            ['infrastructure/backups', 'technical', 'Backups: what is saved, where, and how to restore', false, <<<'MD'
Every night at 03:00 the database is dumped and copied to the S3 bucket `example-backups` (30 days kept). Restore on staging first: `scripts/restore.sh <date>`. Last restore test: 2026-11-28, it took 12 minutes.
MD],
        ];

        foreach ($entries as [$address, $type, $description, $always, $body]) {
            $memory->save(compact('address', 'type', 'description', 'always', 'body'), self::AUTHOR, null);
        }

        $documents->saveText([
            'address' => 'backend/api-v2-proposal',
            'title' => 'API v2: proposal',
            'description' => 'What we would change in a second version of the public API',
            'body' => "# API v2: proposal\n\nA proposal, not a decision (see backend/decision-postgres-json for what was decided).\n\n## Problems of v1\n\n- Pagination by page number breaks when orders arrive during a sync.\n- Errors have three different shapes.\n\n## What v2 would do\n\n- Cursor pagination everywhere.\n- One error format, with a code and a human message.\n",
        ], self::AUTHOR, null);

        $count = $this->project($projects, $tasks);

        $this->info('Added 3 scopes, '.count($entries)." entries, 1 document and a project with {$count} tasks. Open the home page to see them.");

        return self::SUCCESS;
    }

    /** A project halfway through, its tasks shared among the people there are. */
    private function project(ProjectStore $projects, TaskStore $tasks): int
    {
        $projects->save(['key' => 'APP', 'name' => 'Mobile app', 'description' => 'The new app for our customers: orders, invoices, notifications.', 'scope' => 'web']);

        $people = $tasks->people();
        // Nobody to assign to while there are no accounts: the tasks are free.
        $person = fn (?int $n) => $n === null || $people->isEmpty() ? null : $people[$n % $people->count()];

        // Title, status, whose, description.
        $examples = [
            ['Push notifications when an order ships', 'todo', 1, "Tell the customer when the order leaves the warehouse, with the tracking link.\n\nThe shipping date comes from the nightly import, see backend/order-sync.\n\n**Finished when** it works with the app closed, on iOS and Android."],
            ['Empty states for the first visit', 'todo', null, 'What the screens say before there is any order or invoice.'],
            ['Translate the onboarding', 'todo', 0, 'All the texts, in every language: the release checklist is web/release-checklist.'],
            ['Order list, with what changed since the last visit', 'doing', 2, "Show the orders of the last 90 days, newest first.\n\nThe data comes from the nightly job, see backend/order-sync: until the job has run the list can be a day behind, so say when it was updated.\n\n**Finished when** the list opens in under a second with 2,000 orders."],
            ['Login with the company account', 'doing', 0, 'Single sign-on for the customers who ask for it. Try it on staging first (general/environments).'],
            ['Dates wrong on Safari', 'review', 1, 'In the order details the date says «Invalid Date». Probably web/pitfall-safari-dates again.'],
            ['Dark theme', 'backlog', null, ''],
            ['Export the invoices as PDF', 'backlog', null, ''],
            ['Project setup', 'done', 2, ''],
            ['App icon', 'done', 1, ''],
        ];

        foreach ($examples as [$title, $status, $who, $description]) {
            $tasks->create('APP', ['title' => $title, 'status' => $status, 'description' => $description, 'assignee' => $person($who)], self::AUTHOR, null);
        }

        $tasks->note('APP-4', "Branch `order-list`, pull request open.\n\n- Done: the list, paging, pull to refresh.\n- Left: the «updated at» line and the test with 2,000 orders.", self::AUTHOR, null);
        $tasks->note('APP-6', 'Fixed in the date picker, the same cause as last time. To check on an older iPhone.', self::AUTHOR, null);

        return count($examples);
    }
}
