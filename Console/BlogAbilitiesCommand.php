<?php

declare(strict_types=1);

namespace Studeo\Blog\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class BlogAbilitiesCommand extends Command
{
    protected $signature = 'blog:abilities {--force : Replace the generated files if they already exist}';

    protected $description = 'Scaffold custom blog ability storage for the consuming application';

    public function __construct(private readonly Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $paths = $this->generatedPaths();

        if ($this->shouldSkipExistingFiles($paths)) {
            return $this->handleExistingFiles($paths);
        }

        $this->writeFiles($paths);
        $this->components->info('Blog custom ability files generated.');

        return self::SUCCESS;
    }

    /**
     * @return array{migration: string, model: string}
     */
    private function generatedPaths(): array
    {
        return [
            'migration' => $this->migrationPath(),
            'model' => base_path('app/Models/CustomBlogAbility.php'),
        ];
    }

    private function migrationPath(): string
    {
        $existing = $this->files->glob(base_path('database/migrations/*_create_blog_custom_abilities_table.php')) ?: [];

        return $existing[0] ?? base_path('database/migrations/'.date('Y_m_d_His').'_create_blog_custom_abilities_table.php');
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function hasExistingFiles(array $paths): bool
    {
        return $this->files->exists($paths['migration']) || $this->files->exists($paths['model']);
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function shouldSkipExistingFiles(array $paths): bool
    {
        return $this->hasExistingFiles($paths) && ! (bool) $this->option('force');
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function handleExistingFiles(array $paths): int
    {
        if ($this->filesMatchGeneratedContents($paths)) {
            $this->components->info('Blog custom ability files already exist; skipped.');

            return self::SUCCESS;
        }

        $this->components->error($this->existingFilesMessage($paths));

        return self::FAILURE;
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function filesMatchGeneratedContents(array $paths): bool
    {
        return $this->files->exists($paths['migration'])
            && $this->files->exists($paths['model'])
            && $this->files->get($paths['migration']) === CustomBlogAbilityStubs::migration()
            && $this->files->get($paths['model']) === CustomBlogAbilityStubs::model();
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function existingFilesMessage(array $paths): string
    {
        return 'Refusing to overwrite existing files. Use --force to replace '.implode(' and ', array_filter([
            $this->files->exists($paths['migration']) ? $paths['migration'] : null,
            $this->files->exists($paths['model']) ? $paths['model'] : null,
        ])).'.';
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function writeFiles(array $paths): void
    {
        $this->files->ensureDirectoryExists(dirname($paths['migration']));
        $this->files->ensureDirectoryExists(dirname($paths['model']));
        $this->files->put($paths['migration'], CustomBlogAbilityStubs::migration());
        $this->files->put($paths['model'], CustomBlogAbilityStubs::model());
    }
}
