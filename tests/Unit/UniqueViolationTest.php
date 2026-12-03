<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Tests\Unit;

use Illuminate\Database\QueryException;
use PDOException;
use Pharaonic\Laravel\Favorites\Support\FavoriteManager;
use PHPUnit\Framework\TestCase;

class UniqueViolationTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: int|null, 2: string, 3: bool}>
     */
    public function errors(): array
    {
        return [
            'mysql duplicate entry' => ['23000', 1062, "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'favorites_unique_pair'", true],
            'mysql not null' => ['23000', 1048, "SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'favoriter_id' cannot be null", false],
            'mysql foreign key' => ['23000', 1452, 'SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row', false],
            'mysql gone away' => ['HY000', 2006, 'SQLSTATE[HY000]: General error: 2006 MySQL server has gone away', false],
            'pgsql unique violation' => ['23505', 7, 'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "favorites_unique_pair"', true],
            'pgsql not null' => ['23502', 7, 'SQLSTATE[23502]: Not null violation: 7 ERROR: null value in column "favoriter_id"', false],
            'sqlite unique' => ['23000', 19, 'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: favorites.favoriter_type, favorites.favoriter_id, favorites.favoritable_type, favorites.favoritable_id', true],
            'sqlite not null' => ['23000', 19, 'SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: favorites.favoriter_id', false],
            'sqlite locked' => ['HY000', 5, 'SQLSTATE[HY000]: General error: 5 database is locked', false],
            'sqlsrv duplicate key' => ['23000', 2627, 'SQLSTATE[23000]: [Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Violation of UNIQUE KEY constraint', true],
            'sqlsrv unique index' => ['23000', 2601, 'SQLSTATE[23000]: [Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Cannot insert duplicate key row', true],
        ];
    }

    /**
     * @dataProvider errors
     */
    public function test_only_unique_violations_are_recognized(string $sqlState, ?int $driverCode, string $message, bool $unique): void
    {
        $pdo = new PDOException($message);
        $pdo->errorInfo = [$sqlState, $driverCode, $message];

        $exception = new QueryException('insert into "favorites" ...', [], $pdo);

        $this->assertSame($unique, FavoriteManager::isUniqueViolation($exception));
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: string, 3: bool}>
     */
    public function deadlocks(): array
    {
        return [
            'mysql deadlock' => ['40001', 1213, 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock', true],
            'mysql lock wait timeout' => ['HY000', 1205, 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded', false],
            'mysql duplicate entry' => ['23000', 1062, "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x'", false],
            'pgsql deadlock' => ['40P01', 7, 'SQLSTATE[40P01]: Deadlock detected: 7 ERROR: deadlock detected', true],
            'pgsql serialization failure' => ['40001', 7, 'SQLSTATE[40001]: Serialization failure: 7 ERROR: could not serialize access', true],
            'pgsql unique violation' => ['23505', 7, 'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value', false],
            'sqlite locked' => ['HY000', 5, 'SQLSTATE[HY000]: General error: 5 database is locked', false],
            'mariadb snapshot conflict' => ['HY000', 1020, "SQLSTATE[HY000]: General error: 1020 Record has changed since last read in table 'favorites'; try restarting transaction", true],
            'sqlsrv deadlock victim' => ['40001', 1205, 'SQLSTATE[40001]: [Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Transaction was deadlocked', true],
        ];
    }

    /**
     * @dataProvider deadlocks
     */
    public function test_only_deadlocks_are_recognized(string $sqlState, ?int $driverCode, string $message, bool $deadlock): void
    {
        $pdo = new PDOException($message);
        $pdo->errorInfo = [$sqlState, $driverCode, $message];

        $exception = new QueryException('insert into "favorites" ...', [], $pdo);

        $this->assertSame($deadlock, FavoriteManager::isDeadlock($exception));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public function pairViolations(): array
    {
        return [
            'mysql 8' => ["SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'favorites.favorites_unique_pair'", true],
            'mariadb' => ["SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'favorites_unique_pair'", true],
            'pgsql' => ['SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "favorites_unique_pair"', true],
            'sqlite' => ['SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: favorites.favoriter_type, favorites.favoriter_id, favorites.favoritable_type, favorites.favoritable_id', true],
            'another mysql index' => ["SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'favorites.favorites_extra_unique'", false],
            'an index ending like ours' => ["SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'old_favorites_unique_pair'", false],
            'another pgsql index' => ['SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "favorites_extra_unique"', false],
            'another sqlite index' => ['SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: favorites.favoriter_id', false],
            'sqlsrv' => ['SQLSTATE[23000]: [Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Violation of UNIQUE KEY constraint', false],
        ];
    }

    /**
     * @dataProvider pairViolations
     */
    public function test_only_the_pair_index_is_recognized(string $message, bool $pair): void
    {
        $pdo = new PDOException($message);
        $exception = new QueryException('insert into "favorites" ...', [], $pdo);

        $this->assertSame($pair, FavoriteManager::isPairViolation($exception, 'favorites'));
    }
}
