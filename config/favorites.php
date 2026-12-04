<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Favorites table
    |--------------------------------------------------------------------------
    |
    | The table that stores every favorite. The package migration creates it with
    | this name, and the Favorite model reads and writes it. Changing it after the
    | migration ran does not rename the existing table.
    |
    */

    'table' => 'favorites',

    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    |
    | Dispatch FavoriteCreated and FavoriteRemoved when a call inserts or deletes
    | a favorite. Inside a database transaction they wait for the outermost
    | commit, and a rollback drops them. Favorites::withoutEvents() silences
    | them for one callback instead.
    |
    */

    'events' => true,

    /*
    |--------------------------------------------------------------------------
    | Clean up on delete
    |--------------------------------------------------------------------------
    |
    | When a model that uses CanFavorite or HasFavorites is deleted (or force deleted,
    | when it uses SoftDeletes), delete the favorites it gave or received. A soft
    | delete always keeps them, so a restored model keeps its favorites.
    |
    */

    'cleanup_on_delete' => true,

];
