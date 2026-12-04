## Laravel Favorites (pharaonic/laravel-favorites)

Polymorphic favorites between any two Eloquent models, one row per favoriter and favoritable pair, enforced by a unique index. With Boost 2, the `favorites-development` skill covers the full API, events, concurrency and testing; Boost 1, the only Boost for Laravel 10, installs this guideline alone.

### Conventions

- Add `Pharaonic\Laravel\Favorites\Concerns\CanFavorite` to the model that favorites and `Pharaonic\Laravel\Favorites\Concerns\HasFavorites` to the model that is favorited; a model can use both. Run `php artisan migrate` for the `favorites` table.
- `favorite()` and `unfavorite()` return whether this call changed the table, not the state; `toggleFavorite()` returns the new state. Use `hasFavorited()` for the state.
- Prefer `favorite()` / `unfavorite()` with the state the user wants over `toggleFavorite()` for buttons: concurrent toggles are not serialized.
- Count and filter in SQL (`favorites()->count()`, `withCount('favorites')`, `whereFavoritedBy($user)`), never `$post->favorites->count()`.
- `FavoriteCreated` and `FavoriteRemoved` are dispatched after the outermost transaction commits and dropped on rollback. Turn them off with `pharaonic.favorites.events` or, for some calls, `Favorites::withoutEvents(fn () => ...)`.
- Unsaved models throw `InvalidArgumentException` on writes. Register a morph map before storing favorites.

### Main features

@verbatim
<code-snippet name="Favorite, unfavorite and toggle" lang="php">
use Pharaonic\Laravel\Favorites\Concerns\CanFavorite;
use Pharaonic\Laravel\Favorites\Concerns\HasFavorites;

class User extends Authenticatable { use CanFavorite; }
class Post extends Model { use HasFavorites; }

$user->favorite($post);        // true: created; false: already favorited
$user->hasFavorited($post);    // true
$post->favoritedBy($user);     // true, the same row from the other side
$user->toggleFavorite($post);  // false: the new state
$user->unfavorite($post);      // false: there was nothing to remove
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Count and filter in SQL" lang="php">
Post::withCount([
    'favorites',
    'favorites as favorited_by_me' => fn ($query) => $query->whereFavoriter($request->user()),
])->paginate();

Post::whereFavoritedBy($user)->latest()->get();
$user->givenFavorites()->with('favoritable')->latest()->get();
</code-snippet>
@endverbatim
