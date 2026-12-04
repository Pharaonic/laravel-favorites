<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites;

use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Favorites\Support\Transactions;

final class FavoritesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/favorites.php', 'pharaonic.favorites');

        // Holds the events of favorites written inside a transaction until it commits.
        $this->app->singleton(Transactions::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'favorites');

        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event): void {
            $this->transactions()->began($event);
        });
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
            $this->transactions()->committed($event);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            $this->transactions()->rolledBack($event);
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/favorites.php' => $this->app->configPath('pharaonic/favorites.php'),
            ], ['pharaonic', 'laravel-favorites', 'pharaonic-config', 'favorites-config']);

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], ['pharaonic', 'laravel-favorites', 'pharaonic-migrations', 'favorites-migrations']);

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->resourcePath('lang/vendor/favorites'),
            ], ['pharaonic', 'laravel-favorites', 'pharaonic-translations', 'favorites-translations']);
        }
    }

    private function transactions(): Transactions
    {
        $transactions = $this->app->make(Transactions::class);
        assert($transactions instanceof Transactions);

        return $transactions;
    }
}
