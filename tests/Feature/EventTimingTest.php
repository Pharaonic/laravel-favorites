<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;
use Pharaonic\Laravel\Favorites\Events\FavoriteRemoved;
use Pharaonic\Laravel\Favorites\Favorites;
use Pharaonic\Laravel\Favorites\Models\Favorite;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\Post;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\User;

beforeEach(function () {
    $this->dispatched = [];

    Event::listen(FavoriteCreated::class, function (FavoriteCreated $event): void {
        $this->dispatched[] = 'created:'.$event->favoritable->getKey();
    });
    Event::listen(FavoriteRemoved::class, function (FavoriteRemoved $event): void {
        $this->dispatched[] = 'removed:'.$event->favoritable->getKey();
    });
});

test('without a transaction the events are dispatched right away', function () {
    $user = User::create();
    $post = Post::create();

    $user->favorite($post);
    $this->assertSame(['created:'.$post->getKey()], $this->dispatched);

    $user->unfavorite($post);
    $this->assertSame(['created:'.$post->getKey(), 'removed:'.$post->getKey()], $this->dispatched);
});

test('the events wait for the outermost commit', function () {
    $user = User::create();
    $post = Post::create();

    DB::transaction(function () use ($user, $post) {
        DB::transaction(function () use ($user, $post) {
            $user->favorite($post);
        });

        $this->assertSame([], $this->dispatched, 'An inner commit dispatched the event.');
        $this->assertTrue($user->unfavorite($post));
        $this->assertTrue($user->favorite($post));
        $this->assertSame([], $this->dispatched);
    });

    $key = $post->getKey();
    $this->assertSame(['created:'.$key, 'removed:'.$key, 'created:'.$key], $this->dispatched);
});

test('a rollback drops the events', function () {
    $user = User::create();
    $post = Post::create();
    $user->favorite($post);
    $this->dispatched = [];

    try {
        DB::transaction(function () use ($user, $post) {
            $user->unfavorite($post);
            $user->toggleFavorite(Post::create());

            throw new RuntimeException('Roll back.');
        });
    } catch (RuntimeException $exception) {
    }

    $this->assertSame([], $this->dispatched);
    $this->assertTrue($user->hasFavorited($post));
});

test('an inner commit followed by an outer rollback dispatches nothing', function () {
    $user = User::create();
    $post = Post::create();

    DB::beginTransaction();
    DB::transaction(function () use ($user, $post) {
        $user->favorite($post);
    });
    DB::rollBack();

    $this->assertSame([], $this->dispatched);
    $this->assertSame(0, Favorite::query()->count());
});

test('a rolled back inner transaction drops only its own events', function () {
    $user = User::create();
    $kept = Post::create();
    $dropped = Post::create();

    DB::transaction(function () use ($user, $kept, $dropped) {
        $user->favorite($kept);

        try {
            DB::transaction(function () use ($user, $dropped) {
                $user->favorite($dropped);

                throw new RuntimeException('Roll back the inner transaction.');
            });
        } catch (RuntimeException $exception) {
        }
    });

    $this->assertSame(['created:'.$kept->getKey()], $this->dispatched);
    $this->assertFalse($user->hasFavorited($dropped));
});

test('the events can be turned off', function () {
    $this->app['config']->set('pharaonic.favorites.events', false);
    $user = User::create();
    $post = Post::create();

    $this->assertTrue($user->favorite($post));
    $this->assertTrue($user->unfavorite($post));

    $this->assertSame([], $this->dispatched);
});

test('without events silences only the package events', function () {
    $user = User::create();
    $post = Post::create();
    $modelEvents = 0;
    Favorite::created(function () use (&$modelEvents) {
        $modelEvents++;
    });

    $result = Favorites::withoutEvents(function () use ($user, $post) {
        return $user->favorite($post);
    });

    $this->assertTrue($result);
    $this->assertSame([], $this->dispatched);
    $this->assertSame(1, $modelEvents, 'Laravel\'s own model events were silenced too.');

    $user->unfavorite($post);
    $this->assertSame(['removed:'.$post->getKey()], $this->dispatched);
});

test('without events nests and restores the previous state when it throws', function () {
    $user = User::create();
    $first = Post::create();
    $second = Post::create();

    try {
        Favorites::withoutEvents(function () use ($user, $first, $second) {
            Favorites::withoutEvents(function () use ($user, $first) {
                $user->favorite($first);
            });

            $this->assertFalse(Favorites::dispatchesEvents(), 'The inner scope ended the outer one.');
            $user->favorite($second);

            throw new RuntimeException('Leave the scope.');
        });
    } catch (RuntimeException $exception) {
    }

    $this->assertSame([], $this->dispatched);
    $this->assertTrue(Favorites::dispatchesEvents());

    $third = Post::create();
    $user->favorite($third);
    $this->assertSame(['created:'.$third->getKey()], $this->dispatched);
});

test('a favorite written without events stays silent when its transaction commits later', function () {
    $user = User::create();
    $silent = Post::create();
    $heard = Post::create();

    DB::transaction(function () use ($user, $silent, $heard) {
        Favorites::withoutEvents(function () use ($user, $silent) {
            $user->favorite($silent);
        });

        $user->favorite($heard);
    });

    $this->assertSame(['created:'.$heard->getKey()], $this->dispatched);
});

test('consecutive operations do not share state', function () {
    $user = User::create();
    $post = Post::create();

    // A first "request" rolls back with an event pending.
    DB::beginTransaction();
    $user->favorite($post);
    DB::rollBack();

    // A second one commits without writing: the dropped event must not come back.
    DB::transaction(function () {
        Post::create();
    });
    $this->assertSame([], $this->dispatched);

    // A third one writes and commits: exactly its own event.
    DB::transaction(function () use ($user, $post) {
        $user->favorite($post);
    });
    $this->assertSame(['created:'.$post->getKey()], $this->dispatched);
});
