<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * A test case like an application's: RefreshDatabase wraps each test in a
 * transaction that is rolled back, never committed.
 */
abstract class RefreshDatabaseTestCase extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as beginTestTransaction;
    }

    /**
     * Laravel 9 wraps an in-memory SQLite test in no transaction at all; take
     * the path every other database takes, so the test's transaction exists.
     */
    protected function usingInMemoryDatabase()
    {
        return false;
    }

    /**
     * Create the package and fixture tables before the test's transaction begins.
     */
    public function beginDatabaseTransaction(): void
    {
        $this->freshDatabase();
        $this->beginTestTransaction();
    }
}
