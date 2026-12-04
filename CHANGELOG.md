# Changelog

All notable changes to this project are documented here.

## 13.2.0 - 2026-12-04

### Added

- Supports PHP 8.6.
- Laravel Boost resources: a `resources/boost/guidelines/core.blade.php` guideline and a `favorites-development` skill, installed into your coding agent by `php artisan boost:install`. Boost 2 installs both. AI Ready section in the documentation.

### Fixed

- `toggleFavorite()` could throw the pair index's unique violation (SQLSTATE 23505 on PostgreSQL) when other requests kept toggling the same pair: after the index refused the insert and another request removed the favorite before the read, it inserted again, up to three times. It now returns the pair's current state instead.
- A deadlock outside a transaction is retried up to five times in all, after a short random pause that grows with each attempt, instead of three times back to back: MariaDB rolled back the same pair's racing statements again on every immediate retry, so a deadlock could still reach the caller.
- `FavoriteCreated` and `FavoriteRemoved` are dispatched in application tests that use `RefreshDatabase` or `DatabaseTransactions`: the test's own transaction, which never commits, no longer holds them back, so `Event::fake()` sees them.

## 13.1.0 - 2026-12-04

### Added

- `pharaonic.favorites.events` setting (default `true`) to turn `FavoriteCreated` and `FavoriteRemoved` off.
- `Favorites::withoutEvents()` runs a callback without dispatching the package events for the favorites it writes. Scopes nest and restore the previous state when the callback throws.
- English and Arabic translations of the exception messages, under the `favorites` namespace, published with the `favorites-translations` and `pharaonic-translations` tags.
- Upgrade guide in the documentation.

### Changed

- `FavoriteCreated` and `FavoriteRemoved` wait for the outermost transaction on the favorites connection to commit, and are dropped when it rolls back. They were dispatched right after the write, inside the caller's transaction.
- `favorite()` and `favoriteBy()` answer "already favorited" from the pair's unique index refusing the insert, without reading the row.
- `declare(strict_types=1)` in every PHP file, and native return types on internal code.
- The package now declares the `illuminate/container`, `illuminate/events`, and `illuminate/translation` components it uses.

### Fixed

- On MariaDB 11.6.2+ (`innodb_snapshot_isolation`), `favorite()` inside a transaction threw error 1020 when another request had just favorited the same pair; it now returns false. `toggleFavorite()` still needs the row, so it lets error 1020 through, after which the caller retries the transaction, as after a deadlock.

### Compatibility

- Laravel 13 on PHP 8.3, 8.4 or 8.5. MariaDB 11 joins MySQL 8.4, PostgreSQL 16, and SQLite in CI.

### Behavior Changes from 13.0.x

- Event listeners no longer run inside the caller's transaction: they run after it commits, and not at all when it rolls back.

## 13.0.0 - 2026-11-12

First release of the Laravel 13 line, built from 12.0.0.

### Compatibility

- Laravel 13 on PHP 8.3, 8.4 or 8.5. PHP 8.2 is no longer supported on this line.
- The same API and behavior as 12.0.0.

## 12.0.0 - 2026-11-12

First release of the Laravel 12 line, built from 11.0.0.

### Compatibility

- Laravel 12 on PHP 8.2, 8.3, 8.4 or 8.5.
- The same API and behavior as 11.0.0.

## 11.0.0 - 2026-11-12

First release of the Laravel 11 line, built from 10.0.0.

### Compatibility

- Laravel 11 on PHP 8.2, 8.3 or 8.4. PHP 8.1 is no longer supported on this line.
- The same API and behavior as 10.0.0. The relations and scopes declare their generic types (`MorphMany<Favorite, $this>`, `MorphTo<Model, $this>`) for static analysis.

## 10.0.0 - 2026-11-12

First release of the Laravel 10 line, built from 9.0.0.

### Compatibility

- Laravel 10 on PHP 8.1, 8.2 or 8.3. PHP 8.0 is no longer supported on this line.
- The same API and behavior as 9.0.0.

## 9.0.0 - 2026-11-12

First release of the Laravel 9 line, built from 8.0.0.

### Compatibility

- Laravel 9.33+ on PHP 8.0, 8.1 or 8.2. Laravel 9.33 is the first 9.x release that requires a Carbon release (2.62.1+) working on PHP 8.2; with older ones, every date method throws a `TypeError` on PHP 8.2.
- The same API and behavior as 8.0.0.

## 8.0.0 - 2026-11-12

First release of the Laravel 8 line, built from 7.0.0.

### Compatibility

- Laravel 8.75+ on PHP 8.0 or 8.1.
- The same API and behavior as 7.0.0. With `Relation::enforceMorphMap()`, favoriting with an unmapped model throws Laravel's `ClassMorphViolationException` before anything is written.

## 7.0.0 - 2026-11-12

First release of the Laravel 7 line, built from 6.0.0.

### Compatibility

- Laravel 7.30+ on PHP 8.0.
- The same API and behavior as 6.0.0.

## 6.0.0 - 2026-11-12

### Added

- `CanFavorite` for the model that favorites: `favorite()`, `unfavorite()`, `hasFavorited()`, `toggleFavorite()`, and the `givenFavorites()` relation.
- `HasFavorites` for the model that is favorited: `favoriteBy()`, `unfavoriteBy()`, `favoritedBy()`, the `favorites()` relation, and the `whereFavoritedBy()` scope. A model can use both traits.
- The `Favorite` model with `favoriter()` and `favoritable()` relations and `whereFavoriter()` and `whereFavoritable()` scopes.
- A `favorites` table whose unique index keeps each favoriter and favoritable pair to one row, with string ids so integer, UUID, and ULID keys share it.
- `FavoriteCreated` and `FavoriteRemoved` events, dispatched only when a call inserts or deletes a favorite.
- Favorites are deleted with the model that gave or received them, and kept when it is only soft deleted.
- `pharaonic.favorites.table` and `pharaonic.favorites.cleanup_on_delete` settings.

### Compatibility

- Laravel 6.20+ on PHP 8.0.
