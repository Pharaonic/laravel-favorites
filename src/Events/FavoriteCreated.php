<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Events;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Favorites\Models\Favorite;

/**
 * Dispatched once for each favorite this package inserts through favorite(), favoriteBy()
 * or toggleFavorite(): right after the insert, or, inside a transaction, once the
 * outermost one commits. A rollback drops it.
 */
final class FavoriteCreated
{
    public function __construct(
        public Favorite $favorite,
        public Model $favoriter,
        public Model $favoritable,
    ) {
    }
}
