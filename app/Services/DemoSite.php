<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The content of the public demo: an invented team, the examples of mizarel:demo,
 * and a few weeks of work signed by the people of the team and their agents.
 * It is made again every night, so the dates are always recent.
 */
class DemoSite
{
    /** Every address of the demo ends like this: rebuild() refuses to touch an installation with other people. */
    private const DOMAIN = '@example.com';

    private const VISITOR = 'visitor'.self::DOMAIN;

    private const TEAM = [
        ['Anna Keller', 'anna', 'admin'],
        ['Luca Moretti', 'luca', 'writer'],
        ['Sofia Martin', 'sofia', 'writer'],
    ];

    /** Children before parents: the foreign keys stay happy. The search index follows by itself (triggers). */
    private const TABLES = [
        'task_events', 'tasks', 'projects', 'document_versions', 'documents', 'memory_entry_versions',
        'memory_entries', 'mcp_usage', 'personal_access_tokens', 'users',
    ];

    /** The person every visitor is. Without a password hash, so the session has nothing to check it against. */
    public static function visitor(): ?User
    {
        $visitor = User::query()->where('email', self::VISITOR)->first();

        return $visitor?->setRawAttributes(['password' => ''] + $visitor->getAttributes(), true);
    }

    /** Empties the installation and fills it again, in one transaction: who is looking never sees it half done. */
    public function rebuild(): void
    {
        if (! config('mizarel.demo')) {
            throw new RuntimeException('This is not a demo (MIZAREL_DEMO is off): nothing was touched.');
        }

        if (User::query()->where('email', 'not like', '%'.self::DOMAIN)->exists()) {
            throw new RuntimeException('There are real people here (addresses that do not end in '.self::DOMAIN.'): nothing was touched.');
        }

        DB::transaction(function () {
            foreach (self::TABLES as $table) {
                DB::table($table)->delete();
            }

            DB::table('scopes')->update(['parent_id' => null]);
            DB::table('scopes')->where('key', '!=', 'general')->delete();

            $this->people();

            if (Artisan::call('mizarel:demo') !== 0) {
                throw new RuntimeException('The examples could not be added: '.trim(Artisan::output()));
            }

            $this->history();
            $this->usage();
        });
    }

    private function people(): void
    {
        foreach ([...self::TEAM, ['Guest', 'visitor', 'reader']] as [$name, $address, $role]) {
            // Nobody knows these passwords, and the demo has no login.
            User::query()->create(['name' => $name, 'email' => $address.self::DOMAIN, 'role' => $role, 'password' => Str::password(40)]);
        }
    }

    /** The examples are all written now by «demo»: here they get an author of the team and a date of the last weeks. */
    private function history(): void
    {
        $this->sign('memory_entries', fn (int $i) => now()->subDays(26 - $i * 3)->subMinutes($i * 47), ['created_at', 'updated_at']);
        $this->sign('documents', fn () => now()->subDays(5)->subHours(2), ['created_at', 'updated_at']);

        $tasks = DB::table('tasks')->orderBy('number')->get(['id', 'number', 'status']);

        foreach ($tasks as $task) {
            $created = now()->subDays(12 - (int) ceil($task->number / 2))->subMinutes($task->number * 23);
            $by = $this->signature($task->number);

            DB::table('task_events')->where('task_id', $task->id)->where('event', 'create')->update(['created_at' => $created, ...$by]);
            DB::table('tasks')->where('id', $task->id)->update([
                'created_at' => $created,
                'updated_at' => $created,
                'done_at' => $task->status === 'done' ? $created->copy()->addDays(2) : null,
                ...$by,
            ]);
        }

        // The notes are the latest news: today's work, left by the agents.
        $notes = DB::table('task_events')->where('event', 'note')->orderByDesc('id')->pluck('task_id', 'id');

        foreach ($notes->keys()->values() as $i => $id) {
            $at = now()->subMinutes(35 + $i * 95);
            DB::table('task_events')->where('id', $id)->update(['created_at' => $at, ...$this->signature($i * 4 + 1)]);
            DB::table('tasks')->where('id', $notes[$id])->update(['updated_at' => $at]);
        }
    }

    /** @param  callable(int): Carbon  $when */
    private function sign(string $table, callable $when, array $dates): void
    {
        foreach (DB::table($table)->orderBy('id')->pluck('id') as $i => $id) {
            DB::table($table)->where('id', $id)->update([...array_fill_keys($dates, $when($i)), ...$this->signature($i)]);
        }
    }

    /** Someone of the team, every other time through their agent. */
    private function signature(int $i): array
    {
        [$name, $address] = self::TEAM[$i % count(self::TEAM)];

        return [
            'author' => $i % 2 === 1 ? "agent ({$name})" : $name,
            'author_id' => User::query()->where('email', $address.self::DOMAIN)->value('id'),
        ];
    }

    /** What the agents read in the last days, for the home and the activity page. The keys open nothing: no ability, and nobody saw them. */
    private function usage(): void
    {
        foreach (User::query()->where('email', '!=', self::VISITOR)->orderBy('id')->get() as $i => $person) {
            $person->createToken('agent', [])->accessToken->forceFill(['last_used_at' => now()->subMinutes(20 + $i * 75)])->save();

            foreach (range(0, 5) as $day) {
                foreach ([['memory_context', 3, 5200], ['memory_search', 7, 1400], ['task_read', 4, 1900]] as [$tool, $calls, $chars]) {
                    $n = max(1, $calls - $i + $day % 3);
                    DB::table('mcp_usage')->insert(['user_id' => $person->id, 'day' => now()->subDays($day)->toDateString(), 'tool' => $tool, 'calls' => $n, 'chars' => $n * $chars]);
                }
            }
        }
    }
}
