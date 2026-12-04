<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Support;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;

/**
 * Callbacks run once the outermost transaction commits, or once the level they
 * were registered at rolls back. Laravel's own after-commit support starts at 8.19.
 *
 * Laravel lowers the transaction level without an event when a commit fails, so
 * an entry above the level a transaction ends at is treated as rolled back
 * before anything else runs: it never reaches a later, unrelated commit.
 *
 * A transaction that began without an event is not counted: RefreshDatabase
 * and DatabaseTransactions begin the test's transaction with the connection's
 * event dispatcher removed, and roll it back the same way, so it never commits.
 * The transactions above those levels are the outermost ones, as they are in
 * production, and application tests see the events (Event::fake() included).
 *
 * @internal
 */
final class Transactions
{
    /**
     * @var array<string, array<int, array{level: int, commit: Closure|null, rollback: Closure|null}>>
     */
    private array $pending = [];

    /**
     * The levels, per connection, of the open transactions whose beginning was seen.
     *
     * @var array<string, array<int, true>>
     */
    private array $began = [];

    /**
     * Run the callback after the transaction commits, or now when none is open.
     */
    public function afterCommit(ConnectionInterface $connection, Closure $callback): void
    {
        $name = self::name($connection);
        $level = $connection->transactionLevel();

        if ($level <= $this->unseenLevels($name, $level)) {
            $this->discardAbove($name, $level);
            $callback();

            return;
        }

        $this->push($connection, $callback, null);
    }

    /**
     * Run the callback if the current transaction level rolls back.
     */
    public function afterRollback(ConnectionInterface $connection, Closure $callback): void
    {
        $level = $connection->transactionLevel();

        if ($level > $this->unseenLevels(self::name($connection), $level)) {
            $this->push($connection, null, $callback);
        }
    }

    /**
     * A transaction beginning at a level means the earlier ones at that level or above have ended.
     */
    public function began(TransactionBeginning $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();

        $this->forgetAbove($name, $level - 1);
        $this->began[$name][$level] = true;
        $this->discardAbove($name, $level - 1);
    }

    public function committed(TransactionCommitted $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();

        // The transaction that committed was at $level + 1; anything above it ended unnoticed.
        $this->discardAbove($name, $level + 1);
        $this->forgetAbove($name, $level);

        if (! isset($this->pending[$name])) {
            return;
        }

        if ($level > $this->unseenLevels($name, $level)) {
            foreach ($this->pending[$name] as $index => $entry) {
                $this->pending[$name][$index]['level'] = min($entry['level'], $level);
            }

            return;
        }

        $entries = $this->pending[$name];
        unset($this->pending[$name]);

        foreach ($entries as $entry) {
            if ($entry['commit'] !== null) {
                ($entry['commit'])();
            }
        }
    }

    public function rolledBack(TransactionRolledBack $event): void
    {
        $name = (string) $event->connectionName;
        $level = $event->connection->transactionLevel();

        $this->forgetAbove($name, $level);

        if (! isset($this->pending[$name])) {
            return;
        }

        $this->discardAbove($name, $level);
    }

    /**
     * How many of the lowest open levels began without an event, like the
     * transaction RefreshDatabase wraps each test in. Callbacks registered at
     * or below them run now, as outside a transaction.
     */
    private function unseenLevels(string $name, int $level): int
    {
        $this->forgetAbove($name, $level);

        $unseen = 0;

        while ($unseen < $level && ! isset($this->began[$name][$unseen + 1])) {
            $unseen++;
        }

        return $unseen;
    }

    /**
     * Forget the transactions seen beginning above a level: they have ended.
     */
    private function forgetAbove(string $name, int $level): void
    {
        if (! isset($this->began[$name])) {
            return;
        }

        foreach (array_keys($this->began[$name]) as $began) {
            if ($began > $level) {
                unset($this->began[$name][$began]);
            }
        }

        if ($this->began[$name] === []) {
            unset($this->began[$name]);
        }
    }

    /**
     * Drop the entries registered above a level, running their rollback callbacks.
     */
    private function discardAbove(string $name, int $level): void
    {
        if (! isset($this->pending[$name])) {
            return;
        }

        $kept = [];
        $discarded = [];

        foreach ($this->pending[$name] as $entry) {
            if ($entry['level'] > $level) {
                $discarded[] = $entry;
            } else {
                $kept[] = $entry;
            }
        }

        if ($kept === []) {
            unset($this->pending[$name]);
        } else {
            $this->pending[$name] = $kept;
        }

        foreach ($discarded as $entry) {
            if ($entry['rollback'] !== null) {
                ($entry['rollback'])();
            }
        }
    }

    private function push(ConnectionInterface $connection, ?Closure $commit, ?Closure $rollback): void
    {
        $name = self::name($connection);
        $this->discardAbove($name, $connection->transactionLevel());

        $this->pending[$name][] = [
            'level' => $connection->transactionLevel(),
            'commit' => $commit,
            'rollback' => $rollback,
        ];
    }

    private static function name(ConnectionInterface $connection): string
    {
        return $connection instanceof \Illuminate\Database\Connection ? (string) $connection->getName() : '';
    }
}
