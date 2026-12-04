<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;
use Pharaonic\Laravel\Favorites\Events\FavoriteRemoved;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\Post;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\User;
use Pharaonic\Laravel\Favorites\Tests\TestCase;
use RuntimeException;

/**
 * An application's tests wrap each test in a transaction that never commits.
 * The package's events must still reach Event::fake().
 */
class RefreshDatabaseTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as beginTestTransaction;
    }

    /**
     * Laravel 6 wraps an in-memory SQLite test in no transaction at all; take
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

    public function test_the_events_are_dispatched_inside_the_test_transaction(): void
    {
        Event::fake([FavoriteCreated::class, FavoriteRemoved::class]);
        $this->assertSame(1, DB::transactionLevel());

        $user = User::create();
        $post = Post::create();

        $this->assertTrue($user->favorite($post));
        Event::assertDispatchedTimes(FavoriteCreated::class, 1);

        $this->assertTrue($user->unfavorite($post));
        Event::assertDispatchedTimes(FavoriteRemoved::class, 1);

        $this->assertTrue($user->toggleFavorite($post));
        $this->assertFalse($user->toggleFavorite($post));
        Event::assertDispatchedTimes(FavoriteCreated::class, 2);
        Event::assertDispatchedTimes(FavoriteRemoved::class, 2);
    }

    public function test_the_events_wait_for_the_applications_transaction_to_commit(): void
    {
        Event::fake([FavoriteCreated::class]);
        $user = User::create();
        $post = Post::create();

        DB::transaction(function () use ($user, $post) {
            DB::transaction(function () use ($user, $post) {
                $user->favorite($post);
            });

            Event::assertNotDispatched(FavoriteCreated::class);
        });

        Event::assertDispatchedTimes(FavoriteCreated::class, 1);
    }

    public function test_a_rolled_back_application_transaction_drops_the_events(): void
    {
        Event::fake([FavoriteCreated::class]);
        $user = User::create();
        $post = Post::create();

        try {
            DB::transaction(function () use ($user, $post) {
                $user->favorite($post);

                throw new RuntimeException('Roll back.');
            });
        } catch (RuntimeException $exception) {
        }

        Event::assertNotDispatched(FavoriteCreated::class);
        $this->assertFalse($user->hasFavorited($post));

        // The next write in the test transaction is heard right away.
        $user->favorite($post);
        Event::assertDispatchedTimes(FavoriteCreated::class, 1);
    }
}
