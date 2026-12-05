<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Illuminate\Testing\PendingCommand;
use Studeo\Blog\Blog;
use Studeo\Blog\BlogServiceProvider;
use Studeo\Blog\Support\InstalledPackages;
use Symfony\Component\Process\Process;

use function Pest\Laravel\artisan;

/**
 * @param  array<string, mixed>  $parameters
 */
function blogInstallCommand(array $parameters = []): PendingCommand
{
    $command = artisan('blog:install', $parameters);

    if (! $command instanceof PendingCommand) {
        throw new RuntimeException('Expected PendingCommand from artisan(blog:install).');
    }

    return $command;
}

function withIsolatedBlogWorkspace(callable $callback): void
{
    $workspace = sys_get_temp_dir().'/blog-install-test-'.uniqid('', true);
    $originalBasePath = app()->basePath();
    $previousPublishes = ServiceProvider::$publishes;
    $previousPublishGroups = ServiceProvider::$publishGroups;

    File::deleteDirectory($workspace);
    File::makeDirectory($workspace, 0755, true);

    try {
        app()->setBasePath($workspace);
        Blog::flushState();
        ServiceProvider::$publishes = [];
        ServiceProvider::$publishGroups = [];
        (new BlogServiceProvider(app()))->boot();
        $callback($workspace);
    } finally {
        Blog::flushState();
        ServiceProvider::$publishes = $previousPublishes;
        ServiceProvider::$publishGroups = $previousPublishGroups;
        app()->setBasePath($originalBasePath);
        File::deleteDirectory($workspace);
    }
}

it('publishes configuration and migrations idempotently and respects --force', function (): void {
    $packagePath = dirname(__DIR__, 2);

    withIsolatedBlogWorkspace(function (string $workspace) use ($packagePath): void {
        blogInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
            ->expectsOutputToContain('No frontend package selected (headless mode).')
            ->assertSuccessful();

        $configPath = "{$workspace}/config/blog.php";
        $migrations = File::files("{$workspace}/database/migrations");

        expect(File::exists($configPath))->toBeTrue()
            ->and($migrations)->toHaveCount(11);

        $pint = new Process([
            PHP_BINARY,
            "{$packagePath}/vendor/bin/pint",
            '--test',
            $configPath,
            "{$workspace}/database/migrations",
        ], $packagePath);
        $pint->setInput('');
        $pint->run();

        expect($pint->isSuccessful())->toBeTrue($pint->getOutput().$pint->getErrorOutput());

        File::put($configPath, "<?php\n\nreturn ['custom' => true];\n");

        blogInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
            ->expectsOutputToContain('Blog configuration already exists; skipped.')
            ->expectsOutputToContain('Blog migrations already exist; skipped.')
            ->assertSuccessful();

        expect(File::get($configPath))->toBe("<?php\n\nreturn ['custom' => true];\n");

        blogInstallCommand(['--frontend' => 'none', '--force' => true, '--no-interaction' => true])
            ->assertSuccessful();

        expect(File::get($configPath))->toContain("'table_prefix' => 'blog_'");
    });
});

it('prints next steps for livewire, inertia, installed packages, and optional --abilities', function (): void {
    withIsolatedBlogWorkspace(function (string $workspace): void {
        blogInstallCommand(['--frontend' => 'livewire', '--abilities' => true, '--no-interaction' => true])
            ->expectsOutputToContain('composer require studeo/blog-livewire')
            ->expectsOutputToContain('php artisan blog-livewire:install')
            ->assertSuccessful();

        expect(File::exists("{$workspace}/app/Models/CustomBlogAbility.php"))->toBeTrue()
            ->and(File::glob("{$workspace}/database/migrations/*_create_blog_custom_abilities_table.php"))->toHaveCount(1);

        blogInstallCommand(['--frontend' => 'inertia', '--no-interaction' => true])
            ->expectsOutputToContain('composer require studeo/blog-inertia-vue')
            ->expectsOutputToContain('php artisan blog-inertia-vue:install')
            ->assertSuccessful();

        app()->instance(InstalledPackages::class, new InstalledPackages(['studeo/blog-livewire']));

        blogInstallCommand(['--frontend' => 'livewire', '--no-interaction' => true])
            ->expectsOutputToContain('studeo/blog-livewire is already installed. Run: php artisan blog-livewire:install')
            ->assertSuccessful();
    });
});

it('refuses to run in production or with an unknown --frontend value without writing files', function (): void {
    withIsolatedBlogWorkspace(function (string $workspace): void {
        blogInstallCommand(['--frontend' => 'react', '--no-interaction' => true])
            ->expectsOutputToContain('Unknown frontend [react]. Example: php artisan blog:install --frontend=livewire')
            ->assertFailed();

        expect(File::exists("{$workspace}/config/blog.php"))->toBeFalse()
            ->and(File::exists("{$workspace}/database/migrations"))->toBeFalse();

        $originalEnv = app()['env'];
        app()['env'] = 'production';

        try {
            blogInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
                ->expectsOutputToContain('production')
                ->assertFailed();
        } finally {
            app()['env'] = $originalEnv;
        }

        expect(File::exists("{$workspace}/config/blog.php"))->toBeFalse();
    });
});

it('completes without blocking when run in a fresh process with closed stdin', function (): void {
    $packagePath = dirname(__DIR__, 2);

    withIsolatedBlogWorkspace(function (string $workspace) use ($packagePath): void {
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = \Orchestra\Testbench\Foundation\Application::make()->createApplication();
$app->setBasePath($argv[1]);
$app->register(\Studeo\Blog\BlogServiceProvider::class);
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$status = $kernel->call('blog:install');
echo $status.':'.trim($kernel->output());
exit($status);
PHP;

        $process = new Process([PHP_BINARY, '-r', $script, $workspace], $packagePath);
        $process->setInput('');
        $process->setTimeout(15);
        $process->run();

        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput())
            ->and($process->getOutput())->toContain('No frontend package selected (headless mode).')
            ->and(File::exists("{$workspace}/config/blog.php"))->toBeTrue();
    });
});

it('publishes migrations with canonical filenames that deduplicate against package migrations', function (): void {
    $packageMigrations = dirname(__DIR__, 2).'/database/migrations';

    withIsolatedBlogWorkspace(function (string $workspace) use ($packageMigrations): void {
        blogInstallCommand(['--frontend' => 'none', '--no-interaction' => true])
            ->assertSuccessful();

        $publishedNames = array_map(
            static fn (SplFileInfo $file): string => $file->getFilename(),
            File::files("{$workspace}/database/migrations"),
        );
        $packageNames = array_map(
            static fn (SplFileInfo $file): string => $file->getFilename(),
            File::files($packageMigrations),
        );
        sort($publishedNames);
        sort($packageNames);

        expect($publishedNames)->toBe($packageNames);

        $migrator = app('migrator');
        $allFiles = $migrator->getMigrationFiles([
            ...$migrator->paths(),
            "{$workspace}/database/migrations",
        ]);
        $blogFiles = array_filter(
            $allFiles,
            static fn (string $key): bool => str_contains($key, '_create_blog_'),
            ARRAY_FILTER_USE_KEY,
        );

        expect($blogFiles)->toHaveCount(11);

        foreach ($blogFiles as $file) {
            expect($file)->toStartWith("{$workspace}/database/migrations/");
        }

        blogInstallCommand(['--frontend' => 'none', '--force' => true, '--no-interaction' => true])
            ->assertSuccessful();

        expect(File::files("{$workspace}/database/migrations"))->toHaveCount(11);
    });
});
