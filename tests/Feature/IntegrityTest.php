<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Tests\Feature;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;
use Pharaonic\Laravel\Favorites\Models\Favorite;
use Pharaonic\Laravel\Favorites\Support\FavoriteManager;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\Post;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\Sku;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\User;
use Pharaonic\Laravel\Favorites\Tests\TestCase;

class IntegrityTest extends TestCase
{
    public function test_a_favorite_written_by_another_connection_is_reported_as_already_favorited(): void
    {
        $this->useSharedDatabase();
        $user = User::create();
        $post = Post::create();

        // A second, independent connection to the same database, as another request would have.
        $this->app['config']->set('database.connections.other', $this->app['config']->get('database.connections.testing'));
        DB::connection('other')->table('favorites')->insert([
            'favoriter_type' => User::class,
            'favoriter_id' => (string) $user->getKey(),
            'favoritable_type' => Post::class,
            'favoritable_id' => (string) $post->getKey(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::disconnect('other');

        Event::fake([FavoriteCreated::class]);

        // favorite() does not read first: the insert hits the unique index.
        $this->assertFalse($user->favorite($post));
        $this->assertSame(1, Favorite::query()->count());
        Event::assertNotDispatched(FavoriteCreated::class);
    }

    public function test_a_favorite_committed_during_the_callers_transaction_is_found_not_thrown(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite lets one connection write at a time.');
        }

        $user = User::create();
        $post = Post::create();
        $marker = Post::create();

        DB::transaction(function () use ($user, $post, $marker) {
            // MySQL (REPEATABLE READ) and MariaDB take the transaction's snapshot at its first read.
            $this->assertFalse($user->hasFavorited($post));
            $marker->forceFill(['name' => 'kept'])->save();

            $this->insertFromAnotherConnection($user, $post);

            // The refused insert answers: no read that MariaDB 11.6.2+ would refuse
            // with error 1020, which would roll the caller's transaction back.
            $this->assertFalse($user->favorite($post));
            $this->assertFalse($post->favoriteBy($user));
        });

        $this->assertSame('kept', Post::query()->whereKey($marker->getKey())->value('name'));
        $this->assertSame(1, Favorite::query()->count());
    }

    public function test_toggling_a_favorite_committed_during_the_callers_transaction(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite lets one connection write at a time.');
        }

        $user = User::create();
        $post = Post::create();
        $snapshotIsolation = $this->usesMariaDbSnapshotIsolation();

        try {
            DB::transaction(function () use ($user, $post) {
                $this->assertFalse($user->hasFavorited($post));
                $this->insertFromAnotherConnection($user, $post);

                // toggleFavorite() needs the row, so it reads it with a lock.
                $this->assertFalse($user->toggleFavorite($post));
            });
            $this->assertFalse($snapshotIsolation, 'MariaDB did not refuse the locking read.');
            $this->assertSame(0, Favorite::query()->count());
        } catch (QueryException $exception) {
            // MariaDB 11.6.2+ refuses the read and rolls the transaction back; the
            // caller retries it, as after a deadlock, and the retry sees the row.
            $this->assertTrue($snapshotIsolation, $exception->getMessage());
            $this->assertSame(1020, $exception->errorInfo[1] ?? null);
            $this->assertTrue(FavoriteManager::isDeadlock($exception));

            DB::rollBack();
            $this->assertSame(0, DB::transactionLevel());
            $this->assertFalse($user->toggleFavorite($post));
            $this->assertSame(0, Favorite::query()->count());
        }
    }

    public function test_a_toggle_refused_for_a_favorite_removed_before_the_read_is_not_thrown(): void
    {
        $user = User::create();
        $post = Post::create();
        $user->favorite($post);

        // Concurrent toggles of one pair: each time the pair index refuses the
        // insert, another request removes the favorite before the read, and
        // yet another adds it back before an insert could run again.
        $reads = 0;
        Favorite::addGlobalScope('removed-by-another-request', function (Builder $query) use (&$reads) {
            $reads++;
            $query->whereRaw('0 = 1');
        });

        try {
            $this->assertFalse($user->toggleFavorite($post));
        } finally {
            Favorite::clearBootedModels();
        }

        // One read for the refused row and one for the state; no insert ran again.
        $this->assertSame(2, $reads);
        $this->assertSame(1, DB::table('favorites')->count());
    }

    public function test_a_violation_of_another_unique_index_is_not_swallowed(): void
    {
        Schema::table('favorites', function (Blueprint $table) {
            $table->unique(['favoriter_type', 'favoriter_id'], 'favorites_one_per_favoriter');
        });

        $user = User::create();
        $this->assertTrue($user->favorite(Post::create()));

        $this->expectException(QueryException::class);

        $user->favorite(Post::create());
    }

    public function test_a_key_naming_the_pair_index_cannot_hide_another_violation(): void
    {
        Schema::table('favorites', function (Blueprint $table) {
            $table->unique(['favoriter_type', 'favoriter_id'], 'favorites_one_per_favoriter');
        });

        // The key ends up in the SQL bindings and in MySQL's duplicate-entry value.
        $sku = Sku::create(['id' => 'x\' for key \'favorites_unique_pair\' "favorites_unique_pair"']);
        $this->assertTrue($sku->favorite(Post::create()));

        try {
            $sku->favorite(Post::create());
            $this->fail('A violation of another unique index was reported as already favorited.');
        } catch (QueryException $exception) {
            $this->assertTrue(FavoriteManager::isUniqueViolation($exception));
            $this->assertFalse(FavoriteManager::isPairViolation($exception, 'favorites'));
        }

        $this->assertSame(1, Favorite::query()->count());
    }

    public function test_other_database_errors_are_not_swallowed(): void
    {
        $user = User::create();
        $post = Post::create();
        Schema::drop('favorites');

        foreach (['favorite', 'unfavorite', 'hasFavorited', 'toggleFavorite'] as $method) {
            try {
                $user->{$method}($post);
                $this->fail("{$method}() hid a missing table.");
            } catch (QueryException $exception) {
                $this->assertStringContainsString('favorites', $exception->getMessage());
            }
        }
    }

    public function test_an_already_favorited_pair_leaves_the_callers_transaction_usable(): void
    {
        $user = User::create();
        $post = Post::create();
        $user->favorite($post);

        DB::transaction(function () use ($user, $post) {
            $this->assertFalse($user->favorite($post));
            $this->assertFalse($user->toggleFavorite($post));
            $this->assertTrue($user->favorite($post));
            $this->assertSame(1, Post::query()->count());
        });

        $this->assertTrue($user->hasFavorited($post));
    }

    public function test_a_rolled_back_transaction_rolls_the_favorite_back(): void
    {
        $user = User::create();
        $post = Post::create();

        DB::beginTransaction();
        $this->assertTrue($user->favorite($post));
        DB::rollBack();

        $this->assertFalse($user->hasFavorited($post));
    }

    public function test_a_model_event_can_cancel_the_insert(): void
    {
        Favorite::creating(function (Model $favorite) {
            return false;
        });

        Event::fake([FavoriteCreated::class]);
        $user = User::create();
        $post = Post::create();

        $this->assertFalse($user->favorite($post));
        $this->assertFalse($user->toggleFavorite($post));
        $this->assertSame(0, Favorite::query()->count());
        Event::assertNotDispatched(FavoriteCreated::class);
    }

    public function test_a_deadlock_outside_a_transaction_is_retried(): void
    {
        $attempts = $this->deadlockOnCreating(1);

        Event::fake([FavoriteCreated::class]);
        $user = User::create();
        $post = Post::create();

        $this->assertTrue($user->favorite($post));
        $this->assertSame(2, $attempts->count);
        $this->assertSame(1, Favorite::query()->count());
        Event::assertDispatchedTimes(FavoriteCreated::class, 1);
    }

    public function test_a_deadlock_that_keeps_happening_is_thrown(): void
    {
        $attempts = $this->deadlockOnCreating(PHP_INT_MAX);
        $user = User::create();
        $post = Post::create();

        try {
            $user->favorite($post);
            $this->fail('The deadlock was swallowed.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Deadlock found', $exception->getMessage());
        }

        $this->assertSame(5, $attempts->count);
        $this->assertSame(0, Favorite::query()->count());
    }

    public function test_a_deadlock_inside_a_transaction_is_left_to_the_caller(): void
    {
        $attempts = $this->deadlockOnCreating(1);
        $user = User::create();
        $post = Post::create();

        DB::beginTransaction();

        try {
            $user->favorite($post);
            $this->fail('The deadlock was retried inside the caller\'s transaction.');
        } catch (\PDOException $exception) {
            // Laravel 11+ rethrows it as DeadlockException, so the caller's DB::transaction() retries.
            $this->assertStringContainsString('Deadlock found', $exception->getMessage());
        } finally {
            DB::rollBack();
        }

        $this->assertSame(1, $attempts->count);
    }

    /**
     * Insert the pair's favorite through a second connection, as another request would.
     */
    private function insertFromAnotherConnection(User $user, Post $post): void
    {
        $this->app['config']->set('database.connections.other', $this->app['config']->get('database.connections.testing'));
        DB::connection('other')->table('favorites')->insert([
            'favoriter_type' => User::class,
            'favoriter_id' => (string) $user->getKey(),
            'favoritable_type' => Post::class,
            'favoritable_id' => (string) $post->getKey(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
        DB::disconnect('other');
    }

    /**
     * Whether the connection is MariaDB with innodb_snapshot_isolation on (11.6.2+ default).
     */
    private function usesMariaDbSnapshotIsolation(): bool
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return false;
        }

        $version = DB::selectOne('select version() as version');

        if (! is_object($version) || ! str_contains((string) $version->version, 'MariaDB')) {
            return false;
        }

        try {
            $setting = DB::selectOne('select @@innodb_snapshot_isolation as enabled');
        } catch (QueryException $exception) {
            return false;
        }

        return is_object($setting) && (int) $setting->enabled === 1;
    }

    /**
     * Make the first $times inserts of a favorite fail as MySQL's deadlock victim.
     */
    private function deadlockOnCreating(int $times): \stdClass
    {
        $attempts = new \stdClass;
        $attempts->count = 0;

        Favorite::creating(function () use ($attempts, $times) {
            if (++$attempts->count > $times) {
                return;
            }

            $message = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';
            $pdo = new \PDOException($message);
            $pdo->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock; try restarting transaction'];

            throw new QueryException('insert into `favorites` ...', [], $pdo);
        });

        return $attempts;
    }
}
