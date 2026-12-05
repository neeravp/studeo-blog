<?php

declare(strict_types=1);

use Studeo\Blog\Support\Frontend;
use Studeo\Blog\Support\FrontendCatalogue;
use Studeo\Blog\Support\InstalledPackages;

it('lists the supported optional frontend packages without requiring them in core', function (): void {
    $catalogue = new FrontendCatalogue;
    $all = $catalogue->all();

    expect($all)->toHaveCount(2)
        ->and($catalogue->keys())->toBe(['livewire', 'inertia'])
        ->and($catalogue->find('livewire'))->toBeInstanceOf(Frontend::class)
        ->and($catalogue->find('livewire')?->package)->toBe('studeo/blog-livewire')
        ->and($catalogue->find('livewire')?->installCommand)->toBe('blog-livewire:install')
        ->and($catalogue->find('inertia')?->package)->toBe('studeo/blog-inertia-vue')
        ->and($catalogue->find('inertia')?->installCommand)->toBe('blog-inertia-vue:install')
        ->and($catalogue->find('unknown'))->toBeNull();
});

it('checks installed packages using composer metadata or explicit test overrides', function (): void {
    $real = new InstalledPackages;
    $override = new InstalledPackages(['studeo/blog-livewire']);

    expect($real->has('studeo/blog-livewire'))->toBeFalse()
        ->and($real->has('league/commonmark'))->toBeTrue()
        ->and($override->has('studeo/blog-livewire'))->toBeTrue()
        ->and($override->has('studeo/blog-inertia-vue'))->toBeFalse();
});
