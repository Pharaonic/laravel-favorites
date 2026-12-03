<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\Post;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\User;

test('english and arabic have the same messages', function () {
    $english = require __DIR__.'/../../resources/lang/en/messages.php';
    $arabic = require __DIR__.'/../../resources/lang/ar/messages.php';

    $this->assertIsArray($english);
    $this->assertIsArray($arabic);
    $this->assertSame(array_keys($english), array_keys($arabic));

    foreach ($english as $key => $line) {
        preg_match_all('/:[a-z]+/', (string) $line, $placeholders);
        preg_match_all('/:[a-z]+/', (string) $arabic[$key], $translated);
        sort($placeholders[0]);
        sort($translated[0]);
        $this->assertSame($placeholders[0], $translated[0], $key);
    }
});

test('exceptions follow the application locale', function () {
    $post = Post::create();

    $this->app->setLocale('ar');
    $this->assertSame(
        'النموذج المُفضِّل ['.User::class.'] غير محفوظ: احفظه قبل أن يُفضِّل أو يُفضَّل.',
        favoritesMessageOf(function () use ($post) {
            (new User)->favorite($post);
        })
    );

    $this->app->setLocale('en');
    $this->assertSame(
        'The favoriter ['.User::class.'] is not saved: save it before it favorites or is favorited.',
        favoritesMessageOf(function () use ($post) {
            (new User)->favorite($post);
        })
    );
});

test('an application can override the messages', function () {
    $this->app['translator']->addLines(['messages.no_key' => 'No key for :model.'], 'en', 'favorites');

    $user = User::create();
    $post = new Post;
    $post->exists = true;

    $this->assertSame('No key for '.Post::class.'.', favoritesMessageOf(function () use ($user, $post) {
        $user->favorite($post);
    }));
});

test('the migration message is translated', function () {
    $this->app->setLocale('ar');
    $this->app->make(Kernel::class)->call('migrate:rollback');
    Schema::create('favorites', function ($table) {
        $table->bigIncrements('id');
    });

    try {
        $this->app->make(Kernel::class)->call('migrate');
        $this->fail('The migration ran over an existing table.');
    } catch (RuntimeException $exception) {
        $this->assertStringContainsString('الجدول [favorites] موجود بالفعل', $exception->getMessage());
    }
});

/**
 * The message of the InvalidArgumentException the callback throws.
 */
function favoritesMessageOf(callable $callback): string
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return $exception->getMessage();
    }

    test()->fail('No exception was thrown.');
}
