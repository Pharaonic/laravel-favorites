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
        // PDO keeps the driver's own message, without the SQLSTATE prefix, in errorInfo[2].
        $pdo->errorInfo = [$sqlState, $driverCode, (string) preg_replace('/\ASQLSTATE\[\w+\]: [^:]+: \d+ /', '', $message)];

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
     * @return array<string, array{0: string, 1: int, 2: string, 3: bool}>
     */
    public function pairViolations(): array
    {
        $columns = 'favorites.favoriter_type, favorites.favoriter_id, favorites.favoritable_type, favorites.favoritable_id';

        return [
            'mysql 8' => ['23000', 1062, "Duplicate entry 'App\\User-1-App\\Post-1' for key 'favorites.favorites_unique_pair'", true],
            'mariadb' => ['23000', 1062, "Duplicate entry 'App\\User-1-App\\Post-1' for key 'favorites_unique_pair'", true],
            'mysql key name variant' => ['23000', 1586, "Duplicate entry 'x' for key 'favorites_unique_pair'", true],
            'pgsql' => ['23505', 7, "ERROR:  duplicate key value violates unique constraint \"favorites_unique_pair\"\nDETAIL:  Key (favoriter_type)=(x) already exists.", true],
            'sqlite' => ['23000', 19, 'UNIQUE constraint failed: '.$columns, true],
            'another mysql index' => ['23000', 1062, "Duplicate entry 'x' for key 'favorites.favorites_extra_unique'", false],
            'an index ending like ours' => ['23000', 1062, "Duplicate entry 'x' for key 'old_favorites_unique_pair'", false],
            'a mysql value naming our index' => ['23000', 1062, "Duplicate entry 'App\\Sku-x' for key 'favorites_unique_pair'' for key 'favorites.favorites_one_per_favoriter'", false],
            'another pgsql index' => ['23505', 7, "ERROR:  duplicate key value violates unique constraint \"favorites_extra_unique\"\nDETAIL:  Key (favoriter_id)=(x\" violates unique constraint \"favorites_unique_pair\") already exists.", false],
            'another sqlite index' => ['23000', 19, 'UNIQUE constraint failed: favorites.favoriter_type, favorites.favoriter_id', false],
            'a sqlite not null' => ['23000', 19, 'NOT NULL constraint failed: favorites.favoriter_id', false],
            'not a unique violation' => ['HY000', 2006, "MySQL server has gone away for key 'favorites_unique_pair'", false],
            'sqlsrv' => ['23000', 2627, 'Violation of UNIQUE KEY constraint', false],
        ];
    }

    /**
     * @dataProvider pairViolations
     */
    public function test_only_the_pair_index_is_recognized(string $sqlState, int $driverCode, string $driverMessage, bool $pair): void
    {
        $this->assertSame($pair, FavoriteManager::isPairViolation($this->exception($sqlState, $driverCode, $driverMessage, []), 'favorites'));
    }

    public function test_the_sql_bindings_never_decide(): void
    {
        // Laravel appends the SQL with its bindings to the message; a key the
        // application stores may contain anything, including our index name.
        $bindings = ["x' for key 'favorites_unique_pair'", '"favorites_unique_pair"', 'UNIQUE constraint failed: favorites.favoriter_type, favorites.favoriter_id, favorites.favoritable_type, favorites.favoritable_id'];

        $otherIndex = $this->exception('23000', 1062, "Duplicate entry 'x' for key 'favorites.favorites_one_per_favoriter'", $bindings);
        $this->assertStringContainsString("'favorites_unique_pair'", $otherIndex->getMessage());
        $this->assertTrue(FavoriteManager::isUniqueViolation($otherIndex));
        $this->assertFalse(FavoriteManager::isPairViolation($otherIndex, 'favorites'));

        $notNull = $this->exception('23000', 19, 'NOT NULL constraint failed: favorites.favoriter_id', $bindings);
        $this->assertFalse(FavoriteManager::isUniqueViolation($notNull));
        $this->assertFalse(FavoriteManager::isPairViolation($notNull, 'favorites'));
    }

    /**
     * @param  array<int, string>  $bindings
     */
    private function exception(string $sqlState, int $driverCode, string $driverMessage, array $bindings): QueryException
    {
        $pdo = new PDOException('SQLSTATE['.$sqlState.']: '.$driverCode.' '.$driverMessage);
        $pdo->errorInfo = [$sqlState, $driverCode, $driverMessage];

        return new QueryException('insert into "favorites" ("favoriter_id") values (?, ?, ?)', $bindings, $pdo);
    }
}
