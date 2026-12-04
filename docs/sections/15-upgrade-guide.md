## Upgrade Guide

The full list of changes in each release is in the [changelog](https://github.com/Pharaonic/laravel-favorites/blob/11.x/CHANGELOG.md).

### From 11.1 to 11.2

No code changes are required. In tests that use `RefreshDatabase` or `DatabaseTransactions`, 11.1 held `FavoriteCreated` and `FavoriteRemoved` for the test's transaction, which never commits, so `Event::fake()` never saw them; 11.2 dispatches them as it would outside a transaction (see [Events](#events)).

New in 11.2: Laravel Boost resources (see [AI Ready](#ai-ready)).

### From 11.0 to 11.1

No code changes are required, but one behavior changed:

- `FavoriteCreated` and `FavoriteRemoved` now wait for the outermost transaction to commit, and a rollback drops them. Before, they were dispatched right after the write, inside your transaction. A listener that relied on running inside the transaction (to write in the same transaction, for example) now runs after it; move that work into the transaction itself. Outside a transaction nothing changed.

New in 11.1, all optional:

- the `events` setting, and `Favorites::withoutEvents()` to silence the events for one callback (see [Events](#events));
- English and Arabic exception messages, published with `--tag=favorites-translations` (see [Configuration](#configuration)).

If you published the configuration file, add `'events' => true,` to it only when you want to see the setting there; the default applies without it.

### From 10.x to 11.0

11.0.0 has the same API and behavior as 10.0.0; only the Laravel and PHP requirements change. Require `pharaonic/laravel-favorites:^11.0` when you upgrade Laravel.
