## Morph Maps and Ids

### Stored types

The `favoriter_type` and `favoritable_type` columns store `$model->getMorphClass()`: the class name, or its alias when you register a morph map.

```php title="app/Providers/AppServiceProvider.php"
use Illuminate\Database\Eloquent\Relations\Relation;

public function boot()
{
    Relation::morphMap([
        'user' => \App\Models\User::class,
        'post' => \App\Models\Post::class,
    ]);
}
```

With this map a favorite stores `user` and `post`, and `$favorite->favoriter` resolves back to `App\Models\User`. Register the map before you store favorites: rows stored with class names are not rewritten when you add a map later, and lookups for `post` won't find rows stored as `App\Models\Post`.

### Enforced morph maps

With `Relation::enforceMorphMap()`, every model that favorites or is favorited needs an alias. Favoriting with an unmapped model throws Laravel's `ClassMorphViolationException` before anything is written:

```php
Relation::enforceMorphMap([
    'user' => \App\Models\User::class,
    'post' => \App\Models\Post::class,
]);

$user->favorite($product); // ClassMorphViolationException: No morph map defined for model [App\Models\Product].
```

### Type length

Types are limited to 191 characters. A longer class name or alias throws an `InvalidArgumentException` before anything is written; register a shorter alias.

### Integer, UUID and ULID keys

`favoriter_id` and `favoritable_id` are `varchar(64)`, so models with different key types share the table:

```php
$user->favorite($document);     // integer favoriter, UUID favoritable
$document->favorite($comment);  // UUID favoriter, integer favoritable
```

Keys are stored as strings (`42` becomes `'42'`). A key longer than 64 characters throws an `InvalidArgumentException` instead of being cut.

### String keys and collation

The id columns take your connection's collation, and the package doesn't change keys before it stores them. On MySQL and MariaDB the usual collations (`utf8mb4_unicode_ci`, `utf8mb4_0900_ai_ci`) compare text case-insensitively and ignore trailing spaces. Two string keys that differ only that way, such as `abc` and `ABC`, are then the same key to the favorites table: favoriting one reports the other as already favorited. PostgreSQL and SQLite compare keys exactly.

Integer keys, UUIDs and ULIDs aren't affected, as long as each model writes its keys in one case. If your models use string keys that can differ only by case or trailing spaces, store them in one canonical form, or give `favoriter_id` and `favoritable_id` a binary collation (`utf8mb4_bin`) in a migration of your own.

### No foreign keys

The table has no `FOREIGN KEY` constraints. A polymorphic column points at a different table on each row (`users`, `bots`, `posts`), and a foreign key can only reference one table. The package deletes a model's favorites when the model is deleted instead (see [Deletes and Soft Deletes](#deletion-and-soft-deletes)).
