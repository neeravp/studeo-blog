<?php

declare(strict_types=1);

namespace Studeo\Blog\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;
use Studeo\Blog\BlogServiceProvider;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Tests\Support\TestDatabase;
use Studeo\Images\ImagesServiceProvider;
use Studeo\Seo\SeoServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [
            ImagesServiceProvider::class,
            SeoServiceProvider::class,
            BlogServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $connection = TestDatabase::connection();
        TestDatabase::assertSafe($connection['host'], $connection['database']);

        $app['config']->set('database.default', TestDatabase::driver());
        $app['config']->set('database.connections.'.TestDatabase::driver(), $connection);

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        $app->bind(BlogAuthorizer::class, fn (): BlogAuthorizer => new class implements BlogAuthorizer
        {
            public function allows(BlogAuthorizationContext $context): bool
            {
                return true;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing()
    {
        $options = [
            '--drop-views' => true,
            '--path' => [
                (string) realpath(__DIR__.'/Fixtures/database/migrations'),
                (string) realpath(__DIR__.'/../database/migrations'),
            ],
            '--realpath' => true,
        ];

        if (TestDatabase::driver() === 'pgsql') {
            $options['--drop-types'] = true;
        }

        return $options;
    }
}
