<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Support;

use Illuminate\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;
use Pharaonic\Laravel\Favorites\Events\FavoriteCreated;
use Pharaonic\Laravel\Favorites\Events\FavoriteRemoved;
use Pharaonic\Laravel\Favorites\Favorites;
use Pharaonic\Laravel\Favorites\Models\Favorite;
use Pharaonic\Laravel\Favorites\Relations\FavoritesMorphMany;
use Stringable;

/**
 * The one place that reads and writes favorites, shared by CanFavorite and HasFavorites.
 *
 * @internal
 */
final class FavoriteManager
{
    /**
     * The longest morph type the favorites table stores.
     */
    public const TYPE_LENGTH = 191;

    /**
     * The longest key the favorites table stores.
     */
    public const KEY_LENGTH = 64;

    /**
     * How many times a write runs when a concurrent request keeps getting in its way.
     */
    private const ATTEMPTS = 5;

    /**
     * Favorite the favoritable. True when this call created the favorite.
     */
    public static function favorite(Model $favoriter, Model $favoritable): bool
    {
        return self::insert($favoriter, $favoritable, false)[1];
    }

    /**
     * Remove the favorite. True when this call deleted it.
     */
    public static function unfavorite(Model $favoriter, Model $favoritable): bool
    {
        $favorite = self::findPair(self::pair($favoriter, $favoritable));

        return $favorite instanceof Favorite && self::remove($favorite, $favoriter, $favoritable);
    }

    /**
     * Favorite the favoritable, or remove the favorite when it exists. Returns the new state.
     *
     * The insert comes first, so the unique index rather than a read decides
     * which branch runs. Nothing serializes the insert and the delete, so two
     * concurrent toggles of one pair may both remove it, or one may remove the
     * favorite the other just created.
     */
    public static function toggle(Model $favoriter, Model $favoritable): bool
    {
        [$favorite, $created] = self::insert($favoriter, $favoritable, true);

        if ($created) {
            return true;
        }

        // A model event cancelled the insert, or another request removed the
        // favorite the pair index refused it for: report the pair as it is now.
        if ($favorite === null) {
            return self::has($favoriter, $favoritable);
        }

        // When another request deleted it first, the pair is not favorited either way.
        self::remove($favorite, $favoriter, $favoritable);

        return false;
    }

    /**
     * Whether the favoriter favorites the favoritable. False when either one is unsaved.
     */
    public static function has(Model $favoriter, Model $favoritable): bool
    {
        if (! self::isPersisted($favoriter) || ! self::isPersisted($favoritable)) {
            return false;
        }

        return Favorite::query()->where(self::pair($favoriter, $favoritable))->exists();
    }

    /**
     * The favorites given (favoriter) or received (favoritable) by the model.
     *
     * @template TDeclaringModel of Model
     *
     * @param  TDeclaringModel  $parent
     * @return MorphMany<Favorite, TDeclaringModel>
     */
    public static function relation(Model $parent, string $side): MorphMany
    {
        $favorite = new Favorite;
        $table = $favorite->getTable();

        return new FavoritesMorphMany(
            $favorite->newQuery(),
            $parent,
            $table.'.'.$side.'_type',
            $table.'.'.$side.'_id',
            $parent->getKeyName()
        );
    }

    /**
     * Limit a favorites query to one favoriter or favoritable. An unsaved model matches nothing.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function constrain(Builder $query, string $side, Model $model): void
    {
        if (! self::isPersisted($model)) {
            $query->whereRaw('0 = 1');

            return;
        }

        [$type, $key] = self::endpoint($model, $side);

        $query->where($query->qualifyColumn($side.'_type'), $type);
        $query->where($query->qualifyColumn($side.'_id'), $key);
    }

    /**
     * Delete the favorites of a model that is being deleted, unless it is only soft deleted.
     */
    public static function cleanUp(Model $model, string $side): void
    {
        if (! (bool) Config::get('pharaonic.favorites.cleanup_on_delete', true)) {
            return;
        }

        if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
            return;
        }

        $key = self::key($model);

        if ($key === null) {
            return;
        }

        Favorite::query()->toBase()
            ->where($side.'_type', $model->getMorphClass())
            ->where($side.'_id', $key)
            ->delete();
    }

    /**
     * Whether the database refused a row because of a unique index.
     */
    public static function isUniqueViolation(QueryException $exception): bool
    {
        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $sqlState = isset($errorInfo[0]) && is_string($errorInfo[0]) ? $errorInfo[0] : (string) $exception->getCode();
        $driverCode = $errorInfo[1] ?? null;

        // PostgreSQL: unique_violation.
        if ($sqlState === '23505') {
            return true;
        }

        // MySQL and MariaDB: ER_DUP_ENTRY, ER_DUP_ENTRY_WITH_KEY_NAME.
        // SQL Server: duplicate key in a unique index or constraint.
        if (in_array($driverCode, [1062, 1586, 2601, 2627], true)) {
            return true;
        }

        // SQLite reports every constraint failure as code 19; the driver's own
        // message, never the SQL and bindings Laravel appends, tells them apart.
        return $driverCode === 19 && str_starts_with(self::driverMessage($exception), 'UNIQUE constraint failed: ');
    }

    /**
     * Whether the database rolled the statement back to break a deadlock.
     */
    public static function isDeadlock(QueryException $exception): bool
    {
        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $sqlState = isset($errorInfo[0]) && is_string($errorInfo[0]) ? $errorInfo[0] : (string) $exception->getCode();
        $driverCode = $errorInfo[1] ?? null;

        // MySQL and MariaDB report ER_LOCK_DEADLOCK (1213) as 40001, like SQL
        // Server's deadlock victim; PostgreSQL uses 40P01 for deadlock_detected.
        // MariaDB 11.6.2+ (innodb_snapshot_isolation) reports ER_CHECKREAD (1020)
        // when a locking read meets a row committed after the transaction's
        // snapshot, and rolls the whole transaction back, like a deadlock.
        return in_array($sqlState, ['40001', '40P01'], true) || in_array($driverCode, [1213, 1020], true);
    }

    /**
     * Whether the pair index refused the row. Only a unique violation counts, and
     * only the driver's own message is read, never the SQL and bindings Laravel
     * appends to it, so a key that contains the index name can't pass for it:
     *
     * - MySQL and MariaDB end the message with the key name, after the duplicate
     *   value: "... for key 'favorites_unique_pair'" (MySQL 8 adds "favorites.");
     * - PostgreSQL names the constraint on the first line; the values follow in DETAIL;
     * - SQLite lists the index columns and nothing else.
     *
     * False when the message says otherwise, or nothing, so the caller reads the row.
     */
    public static function isPairViolation(QueryException $exception, string $table): bool
    {
        if (! self::isUniqueViolation($exception)) {
            return false;
        }

        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];
        $driverCode = $errorInfo[1] ?? null;
        $message = self::driverMessage($exception);
        $index = preg_quote($table.'_unique_pair', '/');
        $quotedTable = preg_quote($table, '/');

        if (in_array($driverCode, [1062, 1586], true)) {
            return preg_match('/ for key \'(?:'.$quotedTable.'\.)?'.$index.'\'\z/', $message) === 1;
        }

        if (($errorInfo[0] ?? null) === '23505') {
            return preg_match('/\AERROR:\s+duplicate key value violates unique constraint "'.$index.'"(?:\R|\z)/', $message) === 1;
        }

        if ($driverCode === 19) {
            $columns = array_map(static function (string $column) use ($table): string {
                return $table.'.'.$column;
            }, ['favoriter_type', 'favoriter_id', 'favoritable_type', 'favoritable_id']);

            return $message === 'UNIQUE constraint failed: '.implode(', ', $columns);
        }

        return false;
    }

    /**
     * The driver's own error message, without the SQL and bindings Laravel appends.
     */
    private static function driverMessage(QueryException $exception): string
    {
        $errorInfo = is_array($exception->errorInfo) ? $exception->errorInfo : [];

        if (isset($errorInfo[2]) && is_string($errorInfo[2])) {
            return $errorInfo[2];
        }

        $previous = $exception->getPrevious();

        return $previous instanceof \Throwable ? $previous->getMessage() : '';
    }

    /**
     * Dispatch a package event once the outermost transaction on the connection
     * commits (now when none is open), unless events are turned off or
     * Favorites::withoutEvents() is running. Both are decided now, when the
     * favorite is written, not when the transaction commits.
     */
    public static function dispatch(object $event, ConnectionInterface $connection): void
    {
        if (! Favorites::dispatchesEvents()) {
            return;
        }

        Container::getInstance()->make(Transactions::class)->afterCommit($connection, static function () use ($event): void {
            Event::dispatch($event);
        });
    }

    /**
     * A package message in the application's locale.
     *
     * @param  array<string, string|int>  $replace
     */
    public static function message(string $key, array $replace = []): string
    {
        $line = Lang::get('favorites::messages.'.$key, $replace);

        return is_string($line) ? $line : $key;
    }

    /**
     * Insert the favorite, unless the pair already has one.
     *
     * With $needsRow false (favorite()), a refusal by the pair index is the answer:
     * the pair is favorited, and no read follows. Inside a transaction, that read
     * would be a locking read, which MariaDB 11.6.2+ (snapshot isolation) refuses
     * with error 1020 when another request committed the row after the caller's
     * transaction started, rolling the caller's transaction back. toggleFavorite()
     * needs the row, so it reads it, and that error reaches the caller, who retries
     * the transaction as after a deadlock.
     *
     * When the pair index refused the row and the read then misses it, another
     * request removed the favorite in between: the refusal still answers the
     * call, and nothing is inserted again. Inserting again would race the
     * other requests anew; under steady toggling of one pair that could repeat
     * until the attempts ran out, and the refusal reached the caller.
     *
     * @return array{0: Favorite|null, 1: bool} the favorite (null when a model event
     *                                          cancelled the insert, or when the pair
     *                                          index refused it and $needsRow is false
     *                                          or the favorite is already gone), and
     *                                          whether this call created it
     */
    private static function insert(Model $favoriter, Model $favoritable, bool $needsRow): array
    {
        $pair = self::pair($favoriter, $favoritable);

        for ($attempt = 1; ; $attempt++) {
            $favorite = new Favorite($pair);
            $connection = $favorite->getConnection();

            try {
                // Inside a transaction, a savepoint keeps a refused insert from
                // aborting the caller's transaction (PostgreSQL aborts it otherwise).
                $saved = $connection->transactionLevel() > 0
                    ? $connection->transaction(function () use ($favorite): bool {
                        return $favorite->save();
                    })
                    : $favorite->save();
            } catch (QueryException $exception) {
                if (self::isUniqueViolation($exception)) {
                    $isPair = self::isPairViolation($exception, $favorite->getTable());

                    if (! $needsRow && $isPair) {
                        return [null, false];
                    }

                    $existing = self::findPair($pair, true);

                    if ($existing instanceof Favorite || $isPair) {
                        return [$existing, false];
                    }

                    // The driver's message did not name the pair index, and the
                    // favorite is missing: insert again. When it keeps missing,
                    // another unique index refused the row, which is not ours to swallow.
                } elseif (! self::canRetry($exception, $connection)) {
                    throw $exception;
                }

                if ($attempt >= self::ATTEMPTS) {
                    throw $exception;
                }

                self::pause($attempt);

                continue;
            }

            if (! $saved) {
                return [null, false];
            }

            self::dispatch(new FavoriteCreated($favorite, $favoriter, $favoritable), $connection);

            return [$favorite, true];
        }
    }

    /**
     * Delete the favorite. True when this call deleted the row.
     */
    private static function remove(Favorite $favorite, Model $favoriter, Model $favoritable): bool
    {
        $deleted = false;

        for ($attempt = 1; ; $attempt++) {
            try {
                $deleted = Favorite::query()->toBase()->where($favorite->getKeyName(), $favorite->getKey())->delete() > 0;

                break;
            } catch (QueryException $exception) {
                if ($attempt >= self::ATTEMPTS || ! self::canRetry($exception, $favorite->getConnection())) {
                    throw $exception;
                }

                self::pause($attempt);
            }
        }

        if ($deleted) {
            $favorite->exists = false;

            self::dispatch(new FavoriteRemoved($favorite, $favoriter, $favoritable), $favorite->getConnection());
        }

        return $deleted;
    }

    /**
     * The pair's favorite, read from the write connection so a lagging replica
     * can't hide a row the statement before just wrote or kept.
     *
     * With $refused, the unique index just refused the pair's insert. Inside a
     * transaction, a plain read on MySQL (REPEATABLE READ) returns the snapshot
     * the transaction started from, which misses a row another request committed
     * since; a locking read returns it. The refused insert already holds that lock.
     *
     * @param  array{favoriter_type: string, favoriter_id: string, favoritable_type: string, favoritable_id: string}  $pair
     */
    private static function findPair(array $pair, bool $refused = false): ?Favorite
    {
        $query = Favorite::query()->where($pair);
        $query->getQuery()->useWritePdo();

        if ($refused && $query->getQuery()->getConnection()->transactionLevel() > 0) {
            $query->sharedLock();
        }

        return $query->first();
    }

    /**
     * Wait a short, growing, jittered pause before a write runs again, so
     * requests racing for one pair stop colliding at the same moment.
     */
    private static function pause(int $attempt): void
    {
        usleep(random_int(5000, 20000) * $attempt);
    }

    /**
     * Whether a failed statement can simply run again: a deadlock outside a
     * transaction. Inside one, the database rolled the whole transaction back,
     * so only the caller can retry it.
     */
    private static function canRetry(QueryException $exception, ConnectionInterface $connection): bool
    {
        return self::isDeadlock($exception) && $connection->transactionLevel() === 0;
    }

    /**
     * The four columns that identify the favorite of a pair.
     *
     * @return array{favoriter_type: string, favoriter_id: string, favoritable_type: string, favoritable_id: string}
     */
    private static function pair(Model $favoriter, Model $favoritable): array
    {
        [$favoriterType, $favoriterId] = self::endpoint($favoriter, 'favoriter');
        [$favoritableType, $favoritableId] = self::endpoint($favoritable, 'favoritable');

        return [
            'favoriter_type' => $favoriterType,
            'favoriter_id' => $favoriterId,
            'favoritable_type' => $favoritableType,
            'favoritable_id' => $favoritableId,
        ];
    }

    /**
     * The morph type and key the favorites table stores for the model.
     *
     * @return array{0: string, 1: string}
     *
     * @throws InvalidArgumentException when the model is unsaved, or its type or key does not fit
     */
    private static function endpoint(Model $model, string $side): array
    {
        if (! $model->exists) {
            throw new InvalidArgumentException(self::message('unsaved', [
                'side' => self::message($side), 'model' => get_class($model),
            ]));
        }

        $key = self::key($model);

        if ($key === null) {
            throw new InvalidArgumentException(self::message('no_key', [
                'side' => self::message($side), 'model' => get_class($model),
            ]));
        }

        if (mb_strlen($key) > self::KEY_LENGTH) {
            throw new InvalidArgumentException(self::message('key_too_long', [
                'side' => self::message($side), 'model' => get_class($model),
                'length' => mb_strlen($key), 'max' => self::KEY_LENGTH,
            ]));
        }

        $type = $model->getMorphClass();

        if (mb_strlen($type) > self::TYPE_LENGTH) {
            throw new InvalidArgumentException(self::message('type_too_long', [
                'side' => self::message($side), 'model' => get_class($model),
                'length' => mb_strlen($type), 'max' => self::TYPE_LENGTH,
            ]));
        }

        return [$type, $key];
    }

    /**
     * Whether the model is saved and has a usable key.
     */
    private static function isPersisted(Model $model): bool
    {
        return $model->exists && self::key($model) !== null;
    }

    /**
     * The model key as the string the favorites table stores, or null when it has none.
     */
    private static function key(Model $model): ?string
    {
        return self::keyToString($model->getKey());
    }

    /**
     * A key as the string the favorites table stores, or null when it is not a usable key.
     */
    public static function keyToString(mixed $key): ?string
    {
        if (! is_int($key) && ! is_string($key) && ! $key instanceof Stringable) {
            return null;
        }

        $key = (string) $key;

        return $key === '' ? null : $key;
    }
}
