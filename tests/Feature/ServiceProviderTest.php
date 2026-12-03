<?php

declare(strict_types=1);

use Pharaonic\Laravel\Favorites\FavoritesServiceProvider;

test('the provider is registered', function () {
    $this->assertNotEmpty($this->app->getProviders(FavoritesServiceProvider::class));
});

test('the configuration defaults are merged', function () {
    $this->assertSame('favorites', $this->app['config']->get('pharaonic.favorites.table'));
    $this->assertTrue($this->app['config']->get('pharaonic.favorites.events'));
    $this->assertTrue($this->app['config']->get('pharaonic.favorites.cleanup_on_delete'));
});

test('the configuration is published to config pharaonic', function () {
    $source = normalizedPath((string) realpath(__DIR__.'/../../config/favorites.php'));

    foreach (['pharaonic', 'laravel-favorites', 'pharaonic-config', 'favorites-config'] as $tag) {
        $published = publishedPaths(FavoritesServiceProvider::class, $tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(normalizedPath($this->app->configPath('pharaonic/favorites.php')), $published[$source]);
    }
});

test('the migrations are published to database migrations', function () {
    $source = normalizedPath((string) realpath(__DIR__.'/../../database/migrations'));

    foreach (['pharaonic', 'laravel-favorites', 'pharaonic-migrations', 'favorites-migrations'] as $tag) {
        $published = publishedPaths(FavoritesServiceProvider::class, $tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(normalizedPath($this->app->databasePath('migrations')), $published[$source]);
    }
});

test('the translations are published to lang vendor favorites', function () {
    $source = normalizedPath((string) realpath(__DIR__.'/../../resources/lang'));

    foreach (['pharaonic', 'laravel-favorites', 'pharaonic-translations', 'favorites-translations'] as $tag) {
        $published = publishedPaths(FavoritesServiceProvider::class, $tag);

        $this->assertArrayHasKey($source, $published, $tag);
        $this->assertSame(normalizedPath($this->app->resourcePath('lang/vendor/favorites')), $published[$source]);
    }
});
