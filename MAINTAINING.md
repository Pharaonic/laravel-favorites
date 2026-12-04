# Maintaining This Package

This file records package-specific maintainer facts that are safe to keep in the public repository.

## Purpose

Polymorphic favorites between any two Eloquent models: `CanFavorite` for the model that favorites, `HasFavorites` for the model that is favorited, one `favorites` table whose unique index keeps each pair to one row.

## Supported Laravel lines

One branch per Laravel major, from `6.x` to the newest major. Each line's PHP range, `illuminate/*` constraint, and tools follow the Pharaonic Laravel line table. `6.x` runs PHPUnit; later lines run Pest.

## Core library

None. Everything the package does is Eloquent glue.

## Public API invariants

Configuration keys (`pharaonic.favorites.*`), publish tags, and registered Blade, Artisan, macro, and validation names are public API.

- Configuration: `pharaonic.favorites.table` (default `favorites`), `pharaonic.favorites.events` (default `true`), and `pharaonic.favorites.cleanup_on_delete` (default `true`).
- Publish tags: `pharaonic`, `laravel-favorites`, `pharaonic-config`, `favorites-config`, `pharaonic-migrations`, `favorites-migrations`, `pharaonic-translations`, and `favorites-translations`.
- Translations: namespace `favorites`, `resources/lang/{en,ar}/messages.php`; the keys are public API, because applications override them.
- `Favorites::withoutEvents(callable)` returns the callback's result.
- `CanFavorite`: `favorite()`, `unfavorite()`, `hasFavorited()`, `toggleFavorite()`, `givenFavorites()`. `HasFavorites`: `favorites()`, `favoriteBy()`, `unfavoriteBy()`, `favoritedBy()`, `scopeWhereFavoritedBy()`. Neither trait defines a method of the other, so a model can use both.
- `favorite()`, `favoriteBy()`, `unfavorite()`, and `unfavoriteBy()` return whether the call changed the table; `toggleFavorite()` returns the state it left. `hasFavorited()` and `favoritedBy()` return false for an unsaved model; the writes throw `InvalidArgumentException` for one.
- `Models\Favorite` with `favoriter()`, `favoritable()`, `scopeWhereFavoriter()`, `scopeWhereFavoritable()`, and the columns `favoriter_type`, `favoriter_id`, `favoritable_type`, `favoritable_id`.
- `Events\FavoriteCreated` and `Events\FavoriteRemoved`, each with public `$favorite`, `$favoriter`, and `$favoritable`, dispatched only when the call inserted or deleted the row.
- `Support\FavoriteManager`, `Support\Transactions`, `Relations\FavoritesMorphMany`, and `Favorites::dispatchesEvents()` are internal.

## Package-specific constraints

- The migration file name `2026_11_12_000001_create_pharaonic_favorites_table.php` and its class `CreatePharaonicFavoritesTable` never change. The class is named because `6.x` supports Laravel below 8.37, and it carries `Pharaonic` so it never collides with an application's own `CreateFavoritesTable`.
- Later schema changes go in new migrations, never in the released one.
- The migration refuses to run over an existing table: one another package or migration created would lack the unique index.
- Index names start with the table name (`{table}_unique_pair`, `{table}_favoritable_index`), because PostgreSQL index names are unique per schema and `pharaonic/laravel-likes` and `pharaonic/laravel-follows` use the same suffixes. The unique index leads with the favoriter columns, so it also serves `givenFavorites()` and the favoriter cleanup; `{table}_favoritable_index` serves `favorites()`, `withCount('favorites')`, and the favoritable cleanup.
- Uniqueness comes from the `{table}_unique_pair` index, never from a read before the write. For `favorite()`, a unique violation that names the pair index (MySQL, MariaDB, PostgreSQL) or lists its columns (SQLite) is the answer, "already favorited", with no read. Both checks read only the driver's own message (`errorInfo[2]`), never `getMessage()`, which carries the SQL and its bindings, and match the index name anchored where the driver puts it (the end of MySQL's message, the first line of PostgreSQL's, the whole of SQLite's), because a stored key may contain the index name. `toggleFavorite()` needs the row, so it reads it; when the pair index refused the insert and the row is already gone, another request removed the favorite in between, and the call returns the pair's current state without inserting again (retrying raced the other toggles anew and, under steady toggling, leaked the unique violation). When the message doesn't name the pair index, the violation counts only when the pair's row can be read afterwards; if not, the insert is retried, then the exception is rethrown. Inside a transaction that read is a locking read (`sharedLock()`): a plain read under MySQL's REPEATABLE READ returns the transaction's snapshot and misses a row another request committed since.
- MariaDB 11.6.2+ (`innodb_snapshot_isolation=ON`) refuses that locking read with error 1020 when the row was committed after the transaction's snapshot, and rolls the whole transaction back. That is why `favorite()` doesn't read: answering "already favorited" after the read failed would hide that the caller's transaction is gone. `toggleFavorite()` rethrows the error; `isDeadlock()` counts 1020, so outside a transaction the statement is retried like a deadlock. `IntegrityTest` covers both on MariaDB, which runs in CI.
- A deadlock (SQLSTATE `40001` or `40P01`, MySQL error 1213, MariaDB error 1020) on the insert or delete runs the statement again, up to five runs in all with a growing jittered pause between them (as `laravel-reacts`), but only outside a transaction: inside one, the database already rolled the caller's transaction back. Inside one, the insert runs in a savepoint, so for the errors Laravel counts as concurrency errors (deadlocks, and MariaDB's 1020 in its later releases) Laravel raises `DeadlockException`, a `PDOException` rather than a `QueryException`: the package lets it through untouched, and the caller's `DB::transaction()` retries.
- Ids are stored as strings (`varchar(64)`), so the favorites relations compare the parent key as a string in `has()`, `whereHas()`, and `withCount()` (`FavoritesMorphMany`): PostgreSQL refuses `bigint = varchar` and `uuid = varchar`. MySQL uses `CONCAT()` rather than `CAST()`, which fails when the connection collation differs from the table's.
- Events wait for the outermost commit on the favorites connection and are dropped on rollback, through `Support\Transactions` (the same class as `laravel-has-files`), which listens to the connection's transaction events: `ShouldDispatchAfterCommit` needs Laravel 10.30 and `DB::afterCommit()` 8.19. Whether an event is dispatched (`events` setting, `Favorites::withoutEvents()`) is decided when the favorite is written. Levels whose `TransactionBeginning` the tracker never saw do not count: `RefreshDatabase` and `DatabaseTransactions` begin and roll back the test's transaction with the connection's dispatcher removed, so above them the next level is the outermost one, and an application's tests see the events. `tests/RefreshDatabase` covers it. `withoutEvents()` keeps a static counter restored in `finally`, so nothing leaks into the next request or job.
- `phpstan.neon.dist` also analyses `tests/Fixtures`: PHPStan analyses a trait only through a class that uses it.
- `toggleFavorite()` inserts first and deletes the row the unique index points at. Nothing serializes the two steps, so concurrent toggles of one pair are not linearizable; the tests only promise that they never leave two rows.
- `ConcurrencyTest` runs separate PHP processes (`tests/Processes/worker.php`) against a shared database (each toggle worker toggles 50 times, so the race between a refused insert and its read actually happens; `IntegrityTest` reproduces it deterministically): a SQLite file by default, MySQL, MariaDB (driver `mysql`), or PostgreSQL through the `FAVORITES_DB*` environment variables (the `databases` job of `.github/workflows/build.yml`).
- The published-migration test needs a process where the migration class was never declared. `6.x` runs it as a PHPUnit class in separate processes; Pest cannot, so later lines run `tests/Processes/published-migration.php` as a subprocess.
- The RefreshDatabase tests (`tests/RefreshDatabase`) need their own base class, `RefreshDatabaseTestCase`, because they override the trait's methods; Pest gives each file one base class.

## Laravel Boost

From `10.x` on, the package ships Laravel Boost resources: `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/favorites-development/SKILL.md`, checked by `tests/Unit/BoostResourcesTest.php`. They describe only public API, are the same on every line from `10.x` (the `10.x` guideline says the skill needs Boost 2), and change with the API. Boost 1 (1.8, Laravel 10.49+, 11.45.3+, 12.41.1+) installs the guideline only; Boost 2 (Laravel 11.45.3+, 12.41.1+, 13) installs both. Never export-ignore `resources/boost`. The lines below `10.x` have none.

## Branch notes

Fixes land on the oldest affected line and are ported to every later line and `develop`.

## Documentation

`docs/`, published to https://pharaonic.dev/packages/laravel/favorites on every stable release.

Keep this file factual and package-specific. General Pharaonic engineering policy belongs in the private engineering repository, not here.
