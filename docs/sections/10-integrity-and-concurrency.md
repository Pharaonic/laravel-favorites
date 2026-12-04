## Integrity and Concurrency

### The unique index

The `favorites_unique_pair` index on (`favoriter_type`, `favoriter_id`, `favoritable_type`, `favoritable_id`) is what keeps a pair to one row. The package never reads first and writes second: `favorite()` inserts the row, and when the index refuses it because the pair already has one, `favorite()` returns false. Two requests that favorite the same post at the same moment therefore get `true` and `false`, and the table holds one row.

Only a refusal by the pair's unique index counts as "already favorited". MySQL, MariaDB and PostgreSQL name the index in the error, and SQLite lists its columns, so `favorite()` answers from the refusal itself without reading the row. When the error doesn't say which index refused the row, the package reads the pair's row and counts the refusal only when the row is there. Every other database error is thrown: a missing table, a lost connection, a `NOT NULL` failure, or a unique index of your own that refused the row.

Inside a transaction the insert runs in a savepoint, so a refused insert doesn't abort your transaction on PostgreSQL. `toggleFavorite()` needs the existing row, so it reads it with a locking read: a favorite another request committed after your transaction started is still found, where a plain read from MySQL's snapshot would miss it.

### Deadlocks

On MySQL, a favorite and an unfavorite (or two toggles) of the same pair at the same moment can make InnoDB roll back one of the statements to break a deadlock. Outside a transaction, the package runs that statement again, up to five times in all, after a short random pause that grows with each attempt, so the call still returns its normal result. Inside your own transaction, the database has already rolled the whole transaction back, so the deadlock reaches you; run the transaction with retries:

```php
DB::transaction(function () use ($user, $post) {
    $user->favorite($post);
    // ...
}, 3);
```

### MariaDB 11.6 and later

MariaDB 11.6.2 turned on `innodb_snapshot_isolation` by default. A locking read inside a transaction that meets a row committed after the transaction started then fails with error 1020 (`Record has changed since last read`), and MariaDB rolls the whole transaction back.

`favorite()` and `favoriteBy()` never make that read, so they return false and your transaction carries on. `toggleFavorite()` has to read the row to delete it, so the error reaches you as an `Illuminate\Database\QueryException` whose `errorInfo[1]` is `1020`. Your transaction is gone at that point: run it again, as after a deadlock. Laravel 11's `DB::transaction($callback, $attempts)` doesn't recognize this error, so catch it yourself:

```php
use Illuminate\Database\QueryException;

for ($attempt = 1; ; $attempt++) {
    try {
        return DB::transaction(function () use ($user, $post) {
            return $user->toggleFavorite($post);
        });
    } catch (QueryException $exception) {
        if (($exception->errorInfo[1] ?? null) !== 1020 || $attempt === 3) {
            throw $exception;
        }
    }
}
```

### Removing

`unfavorite()` reads the pair's favorite and deletes it by id. The call that deleted the row returns true and dispatches `FavoriteRemoved`; a simultaneous `unfavorite()` deletes nothing and returns false.

### Toggling under concurrency

`toggleFavorite()` inserts first: when the insert works, the pair is now favorited and the call returns true. When the pair already has a favorite, the call deletes it and returns false. Nothing serializes the two steps.

When the unique index refuses the insert and another request removes the favorite before the call can read it, the call doesn't insert again: the pair was favorited when it toggled, and another request already removed it. It returns the pair's state as it reads it then, usually false.

What is guaranteed:

- the table never holds two rows for a pair;
- every call returns the state it left the pair in;
- events are dispatched only for changes the call made.

What is not: two toggles of the same pair at the same moment are not serialized. Starting from "favorited", both may delete the same favorite, so the pair ends up not favorited instead of favorited again. When a user's intent matters, as in a favorite button, send the state the user wants and call `favorite()` or `unfavorite()`.

### Tested databases

The test suite runs on SQLite, MySQL 8.4, MariaDB 11 and PostgreSQL 16, including tests that start several PHP processes, each with its own connection, favoriting, unfavoriting or toggling the same pair at the same moment. On SQLite the database file serializes those writes; MySQL, MariaDB and PostgreSQL run them in parallel.
