## Events

The package dispatches two events, only when a call actually changed the table:

| Event | Dispatched by | Not dispatched |
| --- | --- | --- |
| `Pharaonic\Laravel\Favorites\Events\FavoriteCreated` | `favorite()`, `favoriteBy()`, `toggleFavorite()` when they insert the favorite | When the favorite already existed |
| `Pharaonic\Laravel\Favorites\Events\FavoriteRemoved` | `unfavorite()`, `unfavoriteBy()`, `toggleFavorite()` when they delete the favorite | When there was no favorite, and for the cleanup on delete |

Both have three public properties: `$favorite` (the `Favorite` row), `$favoriter`, and `$favoritable`. In `FavoriteRemoved`, `$favorite` is the deleted row, with `exists` false.

```php title="app/Listeners/NotifyAuthor.php"
namespace App\Listeners;

use App\Notifications\PostFavorited;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;

class NotifyAuthor
{
    public function handle(FavoriteCreated $event)
    {
        if ($event->favoritable instanceof \App\Models\Post) {
            $event->favoritable->author->notify(new PostFavorited($event->favoriter));
        }
    }
}
```

Laravel discovers the listener in `app/Listeners` from the `FavoriteCreated` type of its `handle()` method. To register it yourself, add it in a service provider:

```php title="app/Providers/AppServiceProvider.php"
use App\Listeners\NotifyAuthor;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;

public function boot(): void
{
    Event::listen(FavoriteCreated::class, NotifyAuthor::class);
}
```

### When listeners run

Outside a transaction, the events are dispatched right after the insert or delete. Inside one, they wait until the outermost transaction on the favorites connection commits, so a listener only sees favorites that were saved. A rollback drops them, including an inner transaction that rolls back inside an outer one that commits: only the events of the favorites that were kept are dispatched.

```php
DB::transaction(function () use ($user, $post) {
    $user->favorite($post);   // no event yet
    $order->save();
});                           // FavoriteCreated is dispatched here
```

### In your tests

`RefreshDatabase` and `DatabaseTransactions` wrap each test in a transaction that is rolled back, never committed. The package doesn't count it: a favorite written in the test is dispatched right away, as it would be outside a transaction in production, so `Event::fake()` and `Event::assertDispatched()` see it. A `DB::transaction()` inside the test still holds the events until it commits.

```php
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;

class FavoriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_favoriting_a_post_notifies_its_author()
    {
        Event::fake([FavoriteCreated::class]);
        $user = User::create(['name' => 'Ahmed']);
        $post = Post::create(['title' => 'Hello']);

        $user->favorite($post);

        Event::assertDispatched(FavoriteCreated::class);
    }
}
```

The package recognizes that transaction because Laravel begins it without the connection's transaction events. A transaction your own code begins with the event dispatcher removed from the connection is treated the same way.

### Turning events off

Set `events` to `false` to dispatch neither event:

```php title="config/pharaonic/favorites.php"
'events' => false,
```

To silence them for some calls only, such as an import, use `Favorites::withoutEvents()`. It returns what the callback returns:

```php
use Pharaonic\Laravel\Favorites\Favorites;

$created = Favorites::withoutEvents(function () use ($user, $posts) {
    return $posts->filter(function ($post) use ($user) {
        return $user->favorite($post);
    });
});
```

- It silences `FavoriteCreated` and `FavoriteRemoved` only. Laravel's own events, including the `Favorite` model's `creating` and `created`, and other packages' events still run.
- The decision is taken when a favorite is written: a favorite written inside the callback stays silent even when its transaction commits after the callback returned.
- Calls nest, and the previous state comes back when the callback throws.

### Model events

`FavoriteCreated` comes with the `Favorite` model's own `creating` and `created` events, because the favorite is saved through Eloquent; a `creating` listener that returns false cancels the favorite, and `favorite()` then returns false. The removal deletes the row with a query, so the `Favorite` model's `deleting` and `deleted` events do not fire. Listen to `FavoriteRemoved` instead.
