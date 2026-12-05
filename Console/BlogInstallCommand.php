<?php

declare(strict_types=1);

namespace Studeo\Blog\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Studeo\Blog\Support\FrontendCatalogue;
use Studeo\Blog\Support\InstalledPackages;

final class BlogInstallCommand extends Command
{
    protected $signature = 'blog:install {--force : Overwrite existing published configuration and migration files} {--frontend= : Frontend package guidance to display: none, livewire or inertia} {--abilities : Also scaffold optional custom blog abilities via blog:abilities}';

    protected $description = 'Install Studeo Blog configuration, migrations, and optional frontend setup guidance';

    public function handle(
        Filesystem $files,
        FrontendCatalogue $catalogue,
        InstalledPackages $installed,
    ): int {
        if ($this->refusedInProduction() || $this->refusedForUnknownFrontend($catalogue)) {
            return self::FAILURE;
        }

        $frontendKey = $this->resolveFrontendKey($catalogue);
        $this->publishConfiguration($files);
        $this->publishMigrations($files);

        if ($this->scaffoldCustomAbilitiesFailed()) {
            return self::FAILURE;
        }

        $this->renderNextSteps($frontendKey, $catalogue, $installed);

        return self::SUCCESS;
    }

    private function refusedInProduction(): bool
    {
        if (! $this->laravel->environment('production')) {
            return false;
        }

        $this->components->error('blog:install cannot run in the production environment.');

        return true;
    }

    private function refusedForUnknownFrontend(FrontendCatalogue $catalogue): bool
    {
        $option = $this->option('frontend');

        if ($this->isValidFrontendOption($option, $catalogue)) {
            return false;
        }

        $selected = is_string($option) ? $option : '';
        $this->components->error("Unknown frontend [{$selected}]. Example: php artisan blog:install --frontend=livewire");

        return true;
    }

    private function isValidFrontendOption(mixed $option, FrontendCatalogue $catalogue): bool
    {
        return ! is_string($option) || $option === 'none' || $catalogue->find($option) !== null;
    }

    private function resolveFrontendKey(FrontendCatalogue $catalogue): string
    {
        $option = $this->option('frontend');

        if (is_string($option)) {
            return $option;
        }

        if (! $this->input->isInteractive()) {
            return 'none';
        }

        $options = ['none' => 'None (headless only)'];

        foreach ($catalogue->all() as $frontend) {
            $options[$frontend->key] = $frontend->label;
        }

        $selected = $this->choice('Which frontend package do you plan to install?', $options, 'none');

        return is_string($selected) ? $selected : 'none';
    }

    private function publishConfiguration(Filesystem $files): void
    {
        $exists = $files->exists($this->laravel->configPath('blog.php'));

        if ($this->shouldSkipExisting($exists)) {
            $this->components->info('Blog configuration already exists; skipped.');

            return;
        }

        $this->callSilently('vendor:publish', [
            '--tag' => 'blog-config',
            '--force' => (bool) $this->option('force'),
        ]);
        $this->components->info('Published Blog configuration.');
    }

    private function publishMigrations(Filesystem $files): void
    {
        if ($this->shouldSkipExisting($this->hasPublishedMigrations($files))) {
            $this->components->info('Blog migrations already exist; skipped.');

            return;
        }

        $this->callSilently('vendor:publish', [
            '--tag' => 'blog-migrations',
            '--force' => (bool) $this->option('force'),
        ]);
        $this->components->info('Published Blog migrations.');
    }

    private function hasPublishedMigrations(Filesystem $files): bool
    {
        $matches = $files->glob($this->laravel->databasePath('migrations/*_create_blog_categories_table.php'));

        return is_array($matches) && $matches !== [];
    }

    private function shouldSkipExisting(bool $exists): bool
    {
        return $exists && ! (bool) $this->option('force');
    }

    private function scaffoldCustomAbilitiesFailed(): bool
    {
        if (! (bool) $this->option('abilities')) {
            return false;
        }

        return $this->call('blog:abilities', [
            '--force' => (bool) $this->option('force'),
        ]) !== self::SUCCESS;
    }

    private function renderNextSteps(
        string $frontendKey,
        FrontendCatalogue $catalogue,
        InstalledPackages $installed,
    ): void {
        $frontend = $catalogue->find($frontendKey);

        if ($frontend === null) {
            $this->components->info('No frontend package selected (headless mode).');
            $this->line('Next steps: bind BlogAuthorizer and BlogAuthorContract in a service provider, then run php artisan migrate.');

            return;
        }

        if ($installed->has($frontend->package)) {
            $this->components->info("{$frontend->package} is already installed. Run: php artisan {$frontend->installCommand}");

            return;
        }

        $this->components->info("Selected frontend: {$frontend->label} ({$frontend->package}).");
        $this->line('Next steps:');
        $this->line("  composer require {$frontend->package}");
        $this->line("  php artisan {$frontend->installCommand}");
        $this->line('  php artisan migrate');
    }
}
