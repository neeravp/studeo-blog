# Design

Why studeo/blog is shaped as it is. Observable behavior is in SPEC.md and the supported surface is in API.md.

## Purpose

Blog provides headless blog categories, tags, posts (with draft, scheduled, and published lifecycle), flat comments, reactions, reputation, and moderation as a reusable Laravel package. It is useful without a presentation layer and must not force a host application's identity, authorization, or frontend choices.

## Principles

1. **Headless by default.** The core package exposes domain actions, queries, data objects, and integration contracts. Frontends are optional.
2. **Scalar external identity.** Authors and users are represented by scalar IDs. Identity authenticates callers and supplies those IDs; Blog does not depend on Identity models.
3. **Explicit integration.** Authorization, UI, and host application policy enter through contracts or adapters, not hidden model imports or global assumptions.
4. **One home for each rule.** Design principles live here, observable behavior in SPEC.md, public signatures in API.md, and implementation invariants in the package's maintenance records.
5. **Transactions for mutations.** Multi-write actions use native database transactions and return the resulting domain object or data.
6. **Ledger history is immutable.** Reputation changes append entries. A correction or reversal must be represented as a new entry.
7. **Configuration controls policy.** Reputation values, caps, and moderation thresholds are configuration, not scattered literals.
8. **Small narrative workflows.** Actions read as domain steps and queries remain focused read pipelines. Repositories and presentation layers are not added without a recorded decision. Mutating actions emit `final readonly` scalar/enum events post-commit via `DB::afterCommit()`, throw named `BlogException` subclasses for domain violations, and keep format-only validation rules in dedicated `Studeo\Blog\Rules\` classes rather than `*Input` DTOs.
9. **No speculative frontend coupling.** Optional integrations are separate packages named `studeo/blog-livewire` and `studeo/blog-inertia-vue`; they are not core dependencies. Core ships `Studeo\Blog\Screens`, `Support\FrontendCatalogue`, and `blog:install` (publishing config/migrations and printing setup guidance), while each optional frontend package owns its own `<package>:install` command.
10. **Editorial lifecycle alongside unified moderation.** `BlogPost` tracks editorial publication via `published_at` (`null` for draft, future for scheduled, past or present for published) alongside unified `BlogContentStatus` moderation, `is_enabled`, `is_pinned`, and `is_locked` controls.
11. **Flat comments.** `BlogComment` holds flat comments on a `BlogPost`; Blog does not maintain nested comment hierarchies or separate reply tables.
12. **Content integration is optional.** Blog keeps post metadata cleanly decoupled from body rendering behind `BlogMarkdownRenderer` so an optional structured-content integration (`studeo/content`) can later be added alongside Markdown without making `studeo/content` a core dependency.

## Authentication and authorization

Blog does not authenticate users. The caller supplies an actor ID after Identity has authenticated the request. Blog publishes canonical namespaced abilities through package-owned code and exposes `BlogAuthorizer` with `BlogAuthorizationContext` as its authorization seam. Each operation that requires permission uses that seam. Blog may provide useful policy inputs, but it must not require a User model or select a guard itself.

Ability identifiers are stable package API, not application-configurable role names. The consuming application owns roles, assignments, and mappings from roles to Blog abilities. Configuration may describe abilities or enable features, but it must not silently change the security meaning of a core ability.

Core abilities are cases of the `BlogAbility` backed enum and are never stored in the database. The optional `blog_custom_abilities` table is an application extension registry for custom abilities under the `app.blog.*` namespace. `CustomBlogAbilityService` is the supported write path; the database unique index and `CHECK` constraint provide defense in depth. `BlogAbilityCatalog` caches only the stateless known-ability list, never role mappings or actor decisions.

## Moderation and reputation

Moderation stays explicit: shared `BlogContentStatus` values across posts and comments, a single configured quarantine threshold, idempotent state transitions, and auditable flag resolution. Reputation uses named events, enablement, configured amounts, daily caps, and append-only reversals. Any behavior beyond these rules needs a recorded decision before implementation.

## Blog entity boundary

The frozen Blog entity hierarchy is:

```text
BlogCategory → BlogPost → BlogComment
                        ⇄ BlogTag
                        → BlogImage (featured & inline)
```

`BlogCategory` tracks ordering, `is_pinned`, and `is_enabled` visibility; `blog_posts.category_id` is a required foreign key with cascade cleanup. `BlogPost` owns article metadata (`title`, `slug`, nullable `excerpt` override, `body`, optional `featured_image_id`, `published_at`, `status`, `is_enabled`, `is_pinned`, `is_locked`, `approved_at`, `first_published_awarded`, and engagement counters). Public reads enforce enabled-category, enabled-post, active-status, and published-timestamp visibility, paginate browsable, author-draft, moderation, bookmark, and reputation collections, and expose full post detail graphs through `BlogPostDetailData`, while unified moderation transitions share `BlogModerationTransitionService`.

Blog reactions are one polymorphic `BlogReaction` entity rather than separate like/dislike models, scoped into independent `vote` and `bookmark` lanes so bookmarks coexist with votes without overwriting them.

Authors and actors are opaque scalar IDs. The storage design supports UUID or ULID values supplied by the host Identity contract and never requires a host user table or foreign key. Optional non-PII author metadata crosses the boundary via `BlogAuthorContract` batch lookup (`BlogAuthorData`) without storing profile data in Blog, while canonical Markdown bodies are rendered and sanitized server-side through `BlogMarkdownRenderer`. `BlogImage` tracks uploaded WebP image sets stored via `studeo/images`, attaching featured and inline post images on save and removing deleted or orphaned image directories post-commit.

Canonical abilities are package-owned stable API values spanning `blog.category.*`, `blog.tag.*`, `blog.post.*`, `blog.comment.*`, and `blog.user.suspend`.

## Structured content integration

Simple Markdown authoring remains permanently supported for blog posts. After the separate `studeo/content` package (`ContentDocument → ContentSection → ContentArticle → ContentBlock`) is available, an optional rich structured-layout authoring mode may be offered alongside Markdown without introducing a core dependency or coupling `BlogComment` (which stays flat inline Markdown permanently).

## Deferred decisions

The exact Blog-to-Content integration adapter (`studeo/content`) remains deferred. The core remains headless and scalar-ID based: `BlogServiceProvider` registers zero views, loads opt-in JSON API routes only when `blog.routes.enabled` is `true` and `Blog::ignoreRoutes()` is unused, resolves HTTP actors through `BlogActorResolver`, delegates generic SEO primitives and optional Chromium OG share-card rendering to `studeo/seo` while Blog owns `blog_slug_redirects` (`BlogSlugRedirect`) and privacy/visibility gating (`BlogSeoService`), delegates WebP image validation and storage to `studeo/images` while Blog owns `blog_images` (`BlogImage`), and publishes configuration and migrations via `blog-config` and `blog-migrations`.
