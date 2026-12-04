<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;
use Pharaonic\Laravel\Favorites\Events\FavoriteRemoved;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\Post;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\User;
use Pharaonic\Laravel\Favorites\Tests\RefreshDatabaseTestCase;

/*
 * An application's tests wrap each test in a transaction that never commits.
 * The package's events must still reach Event::fake().
 */

uses(RefreshDatabaseTestCase::class);

test('the events are dispatched inside the test transaction', function () {
    Event::fake([FavoriteCreated::class, FavoriteRemoved::class]);
    expect(DB::transactionLevel())->toBe(1);

    $user = User::create();
    $post = Post::create();

    expect($user->favorite($post))->toBeTrue();
    Event::assertDispatchedTimes(FavoriteCreated::class, 1);

    expect($user->unfavorite($post))->toBeTrue();
    Event::assertDispatchedTimes(FavoriteRemoved::class, 1);

    expect($user->toggleFavorite($post))->toBeTrue()
        ->and($user->toggleFavorite($post))->toBeFalse();
    Event::assertDispatchedTimes(FavoriteCreated::class, 2);
    Event::assertDispatchedTimes(FavoriteRemoved::class, 2);
});

test('the events wait for the applications transaction to commit', function () {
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
});

test('a rolled back application transaction drops the events', function () {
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
    expect($user->hasFavorited($post))->toBeFalse();

    // The next write in the test transaction is heard right away.
    $user->favorite($post);
    Event::assertDispatchedTimes(FavoriteCreated::class, 1);
});
