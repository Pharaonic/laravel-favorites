---
name: favorites-development
description: Add favorites between Eloquent models with pharaonic/laravel-favorites, covering the CanFavorite and HasFavorites traits, favorite/unfavorite/toggle results, relations, counts and scopes, morph maps and key types, events after commit, deletes, configuration, concurrency and testing. Use when letting a model favorite another, showing favorite counts or "favorited by me", listening to favorite events, or testing code that favorites.
---

# Laravel Favorites Development

## When to use this skill

Use this skill when one model favorites another (users favoriting posts, teams favoriting products), when a page shows favorite counts or whether the viewer favorited an item, when code reacts to a favorite being added or removed, or when tests cover any of it.

## Setup

- `composer require pharaonic/laravel-favorites`. The provider is auto-discovered and the migration is loaded from the package: run `php artisan migrate`.
- Optional config: `php artisan vendor:publish --tag=favorites-config` creates `config/pharaonic/favorites.php`:

| Key | Default | Meaning |
| --- | --- | --- |
| `pharaonic.favorites.table` | `favorites` | The table; set it before the first migrate, changing it later doesn't rename the table. |
| `pharaonic.favorites.events` | `true` | Dispatch `FavoriteCreated` and `FavoriteRemoved`. |
| `pharaonic.favorites.cleanup_on_delete` | `true` | Delete a model's favorites when the model is deleted (not soft deleted). |

- Other tags: `favorites-migrations` (the migration), `favorites-translations` (English and Arabic exception messages, under the `favorites` namespace), `laravel-favorites` or `pharaonic` (all of them).

## Declaring models

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Pharaonic\Laravel\Favorites\Concerns\CanFavorite;
use Pharaonic\Laravel\Favorites\Concerns\HasFavorites;

class User extends Authenticatable
{
    use CanFavorite;            // add HasFavorites too if users can be favorited
}

class Post extends Model
{
    use HasFavorites;
}
```

The favoriter needn't be a user, and the package never reads the authenticated user: pass the model explicitly.

## Writing and reading

```php
$user->favorite($post);        // bool: true when this call created the favorite
$user->unfavorite($post);      // bool: true when this call removed it
$user->toggleFavorite($post);  // bool: the new state, true when favorited
$user->hasFavorited($post);    // bool: the state; false when either model is unsaved

$post->favoriteBy($user);      // same as $user->favorite($post)
$post->unfavoriteBy($user);    // same as $user->unfavorite($post)
$post->favoritedBy($user);     // same as $user->hasFavorited($post)
```

- `favorite()` and `unfavorite()` are idempotent and report whether the table changed. Use them with the state the user asked for (a button sends "favorite" or "unfavorite"); a toggle is not idempotent.
- Writing with an unsaved model, a model without a key, a key over 64 characters or a morph type over 191 characters throws `InvalidArgumentException` before anything is written.

## Relations, counts and scopes

```php
$post->favorites();                         // MorphMany of Favorite: favorites received
$user->givenFavorites();                    // MorphMany of Favorite: favorites given

$post->favorites()->count();                // one count query
Post::withCount('favorites')->get();        // favorites_count
Post::whereFavoritedBy($user)->paginate();  // posts the user favorited

Post::withCount([
    'favorites',
    'favorites as favorited_by_me' => fn ($query) => $query->whereFavoriter($request->user()),
])->paginate();                             // (bool) $post->favorited_by_me, no query per row

Post::with('favorites.favoriter')->get();
$user->givenFavorites()->with('favoritable')->latest()->get();
```

`Pharaonic\Laravel\Favorites\Models\Favorite` has `favoriter()` and `favoritable()` (`MorphTo`), the scopes `whereFavoriter($model)` and `whereFavoritable($model)` (an unsaved model matches nothing), and the columns `favoriter_type`, `favoriter_id`, `favoritable_type`, `favoritable_id` (ids stored as strings), `created_at`, `updated_at`.

## Morph maps and keys

- The type columns store `getMorphClass()`. Register `Relation::morphMap()` (or `enforceMorphMap()`) before storing favorites; rows stored with class names aren't rewritten later. Under `enforceMorphMap()`, an unmapped model throws `ClassMorphViolationException` before anything is written.
- Integer, UUID and ULID keys share the table (`varchar(64)`). On MySQL and MariaDB, string keys that differ only by case or trailing spaces count as the same key under the usual collations.

## Events

`Pharaonic\Laravel\Favorites\Events\FavoriteCreated` and `FavoriteRemoved`, each with public `$favorite`, `$favoriter` and `$favoritable`, are dispatched only when a call inserted or deleted the row, once the outermost transaction on the favorites connection commits, and are dropped when it rolls back. Delete cleanups dispatch none, and the `Favorite` model's `deleting`/`deleted` events don't fire on removal (it is a query delete).

```php
use Pharaonic\Laravel\Favorites\Favorites;

Favorites::withoutEvents(fn () => $user->favorite($post)); // returns the callback's result
config(['pharaonic.favorites.events' => false]);           // all events off
```

`withoutEvents()` nests and is decided when the favorite is written, even if the transaction commits later.

## Deletes

Deleting a model through Eloquent deletes the favorites it gave (`CanFavorite`) and received (`HasFavorites`); a soft delete keeps them, `forceDelete()` deletes them. Query deletes (`Post::where(...)->delete()`), raw SQL and cascades skip the cleanup: delete the matching `Favorite` rows yourself.

## Concurrency

- The unique index on the pair, not a read, decides: two simultaneous `favorite()` calls create one row, one returns true.
- Outside a transaction, a deadlock is retried a few times with a short pause; inside your transaction it reaches you (run `DB::transaction($callback, $attempts)`).
- On MariaDB 11.6.2+ (snapshot isolation), `toggleFavorite()` inside a transaction can throw a `QueryException` with error 1020 when another request just favorited the pair; retry the transaction.
- Concurrent toggles of one pair are not serialized: the table never holds two rows and each call returns the state it left, but two toggles may both remove the favorite.

## Pitfalls

- `$post->favorites->count()` loads every favorite; use `favorites()->count()` or `withCount('favorites')`.
- Calling `hasFavorited()` per row of a list runs one query per row; use the `favorited_by_me` count above.
- Changing `pharaonic.favorites.table` after migrating points the package at a table that doesn't exist.
- Assert on exception classes, not messages: messages follow the application's locale.

## Testing

Use your normal database tests (`RefreshDatabase` works: the test's own transaction doesn't hold the events back). Assert state with `hasFavorited()` or `assertDatabaseHas('favorites', [...])` with string ids, and events with `Event::fake([FavoriteCreated::class])` and `Event::assertDispatched(FavoriteCreated::class)`. Inside a `DB::transaction()` in the test, the events are dispatched when it commits.
