# studeo/blog

Headless Laravel blog categories, tags, posts (with draft, scheduled, and published lifecycle), flat comments, reactions, reputation, moderation, images, and SEO.

## Table of Contents

<!-- generated:contents -->
- [Status](#status)
- [What it provides](#what-it-provides)
- [What it does not provide](#what-it-does-not-provide)
- [Authorization extensions](#authorization-extensions)
- [Installation](#installation)
- [Documentation](#documentation)
- [Quality gates](#quality-gates)
- [License](#license)
<!-- /generated:contents -->

## Status

Published for the maintainer's own use and offered as-is under the MIT license. The version line is `0.x`: a minor release may break, so pin `^0.1`. Issues and pull requests may go unanswered; forks are welcome. Security reports go through the private reporting route in [SECURITY.md](SECURITY.md). Optional frontend integrations (`studeo/blog-livewire`, `studeo/blog-inertia-vue`) are separate packages.

## What it provides

- Blog categories, tags, and posts with draft, scheduled, and published editorial states
- Author-supplied excerpt overrides and computed reading-time estimates
- Pin, lock, enable/disable, and view-count workflows
- Flat comments per post with profanity and link moderation
- Scope-separated reactions (votes and bookmarks), flags, user suspensions, and unified moderation
- Configurable append-only reputation ledger and leaderboard queries
- Typed non-PII author boundary (`BlogAuthorData` batch resolution) and sanitized server-side CommonMark rendering (`BlogMarkdownRenderer`, including `++underlined++` inline syntax)
- Optional WebP featured and inline image uploads and attachment lifecycle (`BlogImage`, `UploadBlogImageAction`, `PruneOrphanedBlogImagesAction`) via `studeo/images`
- Canonical `Studeo\Blog\Screens` metadata map, opt-in JSON HTTP routes (`blog.routes.enabled` / `Blog::ignoreRoutes()`), and guest read-only policy enforcement (`BlogGuestAccessService`)
- Headless SEO metadata (`BlogPosting` JSON-LD, `BreadcrumbList`, Open Graph, Twitter Cards), canonical URLs, slug redirect tracking (`BlogSlugRedirect`), and social share cards via `studeo/seo`
- `blog:install` setup command (`Support\FrontendCatalogue`) and `blog:abilities` custom ability scaffolder
- Typed data objects and focused query/action classes

## What it does not provide

Blog does not authenticate users, own a users table, choose an authorization guard, or render a frontend. Identity is expected to authenticate callers and provide scalar actor IDs (or via `BlogActorResolver` for HTTP requests). Authorization is supplied by the host application.

The core is headless and registers zero views and zero routes by default. Optional integrations are separate packages named `studeo/blog-livewire` and `studeo/blog-inertia-vue`; neither is a core dependency. Each optional frontend owns its own `<package>:install` command, while `blog:install` publishes core config/migrations and displays setup guidance.

## Authorization extensions

Blog core abilities are defined only by the `BlogAbility` backed enum. Blog actions never load core abilities from the database.

Applications that need custom abilities may run `blog:abilities`. The command publishes two files: a migration for `blog_custom_abilities` and `App\Models\CustomBlogAbility`. It refuses to overwrite existing files unless `--force` is supplied and never overwrites any other file.

Custom abilities must use the `app.blog.*` namespace. Use `CustomBlogAbilityService` from controllers, commands, actions, and importers. Raw SQL bypasses this service and requires database constraints plus explicit `BlogAbilityCatalog` cache invalidation or rebuild.

The generated migration includes a unique key index and a `CHECK` constraint. Consumers must verify their database version and settings because older MySQL versions ignored `CHECK` constraints, and SQLite and MariaDB can disable `CHECK` enforcement. Database-specific trigger recipes are optional hardening and are documented separately.

## Installation

```bash
composer require studeo/blog:^0.1
php artisan blog:install
```

Run `php artisan blog:install` with optional `--frontend=none|livewire|inertia`, `--abilities`, and `--force`. Laravel package discovery registers `Studeo\Blog\BlogServiceProvider`; the core remains headless and does not require a frontend package. The provider merges configuration, registers `bindIf` defaults for `BlogAuthorizer`, `BlogAuthorContract`, `BlogMarkdownRenderer`, and `BlogActorResolver`, loads migrations, registers `blog:abilities` and `blog:install`, exposes `blog-config` and `blog-migrations` publish tags, and loads opt-in JSON API routes only when `blog.routes.enabled` is `true` and `Blog::ignoreRoutes()` has not been called, with zero views registered by core.

## Documentation

- DESIGN.md describes principles and boundaries.
- SPEC.md describes observable behavior.
- API.md describes the public surface.
- SECURITY.md describes the security model and hardening controls.

## Quality gates

The package uses Pint for formatting, Larastan/PHPStan for static analysis, and `studeo/check` for architectural compliance. The test suite verifies both PostgreSQL and MySQL and refuses non-local hosts or database names not ending in `_test`.

Run the package-local checks with:

```bash
php -d memory_limit=1G vendor/bin/pest < /dev/null
php -d memory_limit=1G vendor/bin/pest -c phpunit.mysql.xml.dist < /dev/null
vendor/bin/pint --test
php -d memory_limit=1G vendor/bin/phpstan analyse -c phpstan.neon.dist --memory-limit=1G < /dev/null
vendor/bin/check < /dev/null
```

## License

MIT.
