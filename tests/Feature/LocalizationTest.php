<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\Post;
use Pharaonic\Laravel\Favorites\Tests\Fixtures\User;
use Pharaonic\Laravel\Favorites\Tests\TestCase;
use RuntimeException;

class LocalizationTest extends TestCase
{
    public function test_english_and_arabic_have_the_same_messages(): void
    {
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
    }

    public function test_exceptions_follow_the_application_locale(): void
    {
        $post = Post::create();

        $this->app->setLocale('ar');
        $this->assertSame(
            'النموذج المُفضِّل ['.User::class.'] غير محفوظ: احفظه قبل أن يُفضِّل أو يُفضَّل.',
            $this->messageOf(function () use ($post) {
                (new User)->favorite($post);
            })
        );

        $this->app->setLocale('en');
        $this->assertSame(
            'The favoriter ['.User::class.'] is not saved: save it before it favorites or is favorited.',
            $this->messageOf(function () use ($post) {
                (new User)->favorite($post);
            })
        );
    }

    public function test_an_application_can_override_the_messages(): void
    {
        $this->app['translator']->addLines(['messages.no_key' => 'No key for :model.'], 'en', 'favorites');

        $user = User::create();
        $post = new Post;
        $post->exists = true;

        $this->assertSame('No key for '.Post::class.'.', $this->messageOf(function () use ($user, $post) {
            $user->favorite($post);
        }));
    }

    public function test_the_migration_message_is_translated(): void
    {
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
    }

    private function messageOf(callable $callback): string
    {
        try {
            $callback();
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }

        $this->fail('No exception was thrown.');
    }
}
