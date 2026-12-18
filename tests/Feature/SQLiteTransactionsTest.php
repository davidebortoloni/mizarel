<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

/** Two agents writing at the same time wait for each other, on every supported PHP. */
class SQLiteTransactionsTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'mizarel');

        foreach (['first', 'second'] as $name) {
            config(["database.connections.{$name}" => [...config('database.connections.sqlite'), 'url' => null, 'database' => $this->file, 'journal_mode' => 'wal', 'busy_timeout' => 50]]);
        }

        DB::connection('first')->statement('create table counters (n integer)');
        DB::connection('first')->table('counters')->insert(['n' => 1]);
    }

    protected function tearDown(): void
    {
        DB::purge('first');
        DB::purge('second');
        array_map(fn ($file) => is_file($file) && unlink($file), [$this->file, "{$this->file}-wal", "{$this->file}-shm"]);

        parent::tearDown();
    }

    public function test_a_transaction_takes_the_write_lock_when_it_starts(): void
    {
        [$first, $second] = [DB::connection('first'), DB::connection('second')];

        $first->beginTransaction();
        $first->table('counters')->value('n');

        // The second one cannot even start, so it can never read something that is about to change.
        try {
            $second->transaction(fn () => $this->fail('The second transaction started while the first was open.'));
        } catch (PDOException|QueryException $e) {
            $this->assertStringContainsString('database is locked', $e->getMessage());
        }

        $first->table('counters')->update(['n' => 2]);
        $first->commit();

        // The connection that had to give up still works, and sees what the first one wrote.
        $second->transaction(fn () => $second->table('counters')->update(['n' => $second->table('counters')->value('n') + 1]));
        $this->assertSame(3, (int) $first->table('counters')->value('n'));

        // A failure in the middle undoes everything.
        try {
            $second->transaction(function () use ($second) {
                $second->table('counters')->update(['n' => 99]);

                throw new \RuntimeException('stop');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(3, (int) $first->table('counters')->value('n'));
        $this->assertSame(0, $second->transactionLevel());
    }
}
