<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites;

use Illuminate\Support\Facades\Config;

/**
 * Package-wide controls for favorites.
 */
final class Favorites
{
    /**
     * How many withoutEvents() callbacks are running.
     */
    private static int $silenced = 0;

    /**
     * Run the callback without dispatching FavoriteCreated or FavoriteRemoved
     * for the favorites it writes, and return its result.
     *
     * The decision is taken when a favorite is written, so a favorite written in
     * the callback stays silent when its transaction commits after the callback
     * returned. Scopes nest, and the previous state comes back even when the
     * callback throws. Laravel's own events and other packages' events still run.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public static function withoutEvents(callable $callback): mixed
    {
        self::$silenced++;

        try {
            return $callback();
        } finally {
            self::$silenced--;
        }
    }

    /**
     * Whether a favorite written now dispatches its event: the events setting is
     * on and no withoutEvents() callback is running.
     *
     * @internal
     */
    public static function dispatchesEvents(): bool
    {
        return self::$silenced === 0 && (bool) Config::get('pharaonic.favorites.events', true);
    }
}
