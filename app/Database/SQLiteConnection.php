<?php

namespace App\Database;

use Illuminate\Database\SQLiteConnection as BaseConnection;
use Throwable;

/**
 * Makes `transaction_mode` of config/database.php work on PHP 8.3 too: Laravel
 * follows it only from PHP 8.4. Without IMMEDIATE a transaction that reads and
 * then writes fails with «database is locked» as soon as someone else writes in
 * between; with it the second writer waits for its turn (`busy_timeout`).
 */
class SQLiteConnection extends BaseConnection
{
    protected function executeBeginTransactionStatement()
    {
        if (version_compare(PHP_VERSION, '8.4.0', '>=')) {
            parent::executeBeginTransactionStatement();

            return;
        }

        $pdo = $this->getPdo();
        $mode = $this->getConfig('transaction_mode') ?? 'DEFERRED';

        // PDO has to believe it opened the transaction itself, or its commit() refuses to close it.
        $pdo->beginTransaction();

        try {
            $pdo->exec('ROLLBACK');
            $pdo->exec("BEGIN {$mode} TRANSACTION");
        } catch (Throwable $e) {
            // The lock did not come in time: leave PDO without a transaction, so the connection can be used again.
            $pdo->exec('BEGIN');
            $pdo->rollBack();

            throw $e;
        }
    }
}
