# Changelog

Breaking and notable changes per release, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). While the version is `0.x`, a minor release may break.

## [Unreleased]

## [0.1.0]

First release: headless Laravel blog core under `Studeo\Blog\` with categories, tags, draft/scheduled/published posts, excerpt overrides, reading-time estimation, flat comments, scope-separated vote and bookmark reactions, flags, user suspensions, unified moderation, append-only capped reputation ledger with exact reversals, batch non-PII author resolution (`BlogAuthorData`), sanitized CommonMark GFM and inline underline rendering, WebP featured and inline image attachments via `studeo/images`, headless SEO metadata and slug redirects via `studeo/seo`, canonical `BlogAbility` enum and `blog:abilities` custom ability scaffolder, canonical `Screens` map, opt-in JSON HTTP API (`Blog::ignoreRoutes()`), `php artisan blog:install`, `InputData`/`OutputData` DTOs, post-commit domain events, and dual PostgreSQL/MySQL support.
