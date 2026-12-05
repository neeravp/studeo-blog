# Specification

Observable behavior of studeo/blog. Public names and signatures are listed in API.md; implementation structure is not part of this specification.

## Scope

The package manages blog categories, tags, posts, flat comments, reactions, flags, suspensions, moderation states, reputation ledger entries, slug redirects, and uploaded images. It does not manage host users, authentication, or frontend rendering.

## Identity

External authors and users are opaque scalar IDs. The package does not require an external users table and must support UUID or ULID values supplied by the host Identity contract. Authentication is performed by the host application before a Blog operation is called. When resolving author profiles via `BlogAuthorContract`, only non-PII `BlogAuthorData` metadata (`id`, `name`, `username`, `avatar_url`) crosses the boundary (no `email`), defaulting safely to `NullBlogAuthorResolver` when unbound.

## Content

- Categories and tags have unique names and slugs. Explicit category, tag, and post slugs enforce lowercase alphanumeric hyphenated format (`regex`), while blank, symbol-only, or emoji-only names/titles generate clean lowercase `category-`, `tag-`, or `post-` fallback slugs. Categories may be pinned (`is_pinned`) and enabled/disabled (`is_enabled`); deleting a category cascades its owned posts and comments (cleaning up polymorphic reactions, flags, slug redirects, and attached images), while deleting a tag detaches post associations without deleting posts. Updating a category, tag, or post slug records the retired slug in `blog_slug_redirects` (`BlogSlugRedirect`), prevents self-redirect loops when renaming back or creating an entity with a retired slug, and removes stale redirects on deletion.
- Posts belong to a required category (`category_id`), carry editorial publication metadata (`published_at`, where `null` is a draft, future is scheduled, and past or present is published), optional `excerpt` override, optional `featured_image_id`, and lifecycle flags (`status`, `is_enabled`, `is_pinned`, `is_locked`). A post is publicly visible only when its category is enabled, the post itself is enabled and active, and `published_at` is non-null and no later than the current time.
- Creating a post checks `BlogParticipationGuard`, verifies target category existence, enforces `BlogAbility::PostPublish`, `BlogAbility::PostPin`, and `BlogAbility::PostLock` when requested, validates uploaded image ownership, applies profanity filtering into `PendingModeration` without enforcing comment link caps on posts, reconciles featured and inline body images (`BlogImageAttachmentService`), synchronizes tags, and awards `post_published` reputation once when first published as `Active`.
- Updating a post enforces active-suspension checks, verifies target category existence and image ownership, preserves existing `author_id`, `published_at`, `is_pinned`, and `is_locked` flags, re-applies profanity filtering across title, excerpt, and body edits without auto-approving non-active posts, reconciles attached/detached images, and synchronizes tags including empty arrays.
- Posts may be published, scheduled, unpublished back to draft, pinned, locked, enabled/disabled, and viewed (`RecordBlogPostViewAction`) idempotently with post-commit events suppressed on no-ops and rollbacks. Deleting a post removes owned polymorphic reactions/flags/redirects and deletes attached `BlogImage` records and disk directories post-commit (`BlogContentCleanupService`), reversing the exact recorded `post_published` ledger award if present.
- Comments (`BlogComment`) belong to a `BlogPost`, remain flat without nesting, reject creation or editing when the post is locked (`PostLockedException`) or the actor is suspended, filter profanity and configured comment link limits into `PendingModeration` on creation and editing, adjust `comments_count` only when active, award `comment_approved` once on first active approval, and reverse recorded `comment_approved` points and clean up polymorphic reactions/flags on deletion.
- Authored bodies store canonical Markdown in `body`. Server-side reads render sanitized HTML into `body_html` via `BlogMarkdownRenderer` (full GitHub Flavored Markdown plus safe `++underlined++` inline syntax for posts via `render()`, inline formatting only for comments via `renderInline()`), escaping raw HTML (`html_input => 'escape'`), blocking unsafe URI schemes (`allow_unsafe_links => false`), bounding block nesting (`max_nesting_level`), and adding `rel="nofollow ugc noopener noreferrer"` to external links.
- Image uploads (`UploadBlogImageAction`) require `blog.images.enabled = true`, non-suspended status (`BlogParticipationGuard`), and at least one authoring ability (`PostCreate`, `PostUpdate`), storing WebP variants via `studeo/images` into unattached `BlogImage` records, while `PruneOrphanedBlogImagesAction` prunes unattached drafts older than `blog.images.orphan_ttl_hours`.

## Reactions

Reactions target posts and comments only. Reactions are separated by scope (`vote` for `like`/`dislike` and `bookmark` for `bookmark`) and are unique per `(user_id, reactable_type, reactable_id, scope)`, allowing votes and bookmarks to coexist independently. Toggling a reaction checks active suspensions via `BlogParticipationGuard`, locks existing rows transactionally (`lockForUpdate()`), creates, changes, or removes the user's current reaction within that scope, and maintains `likes_count`, `dislikes_count`, and `bookmarks_count` on posts and comments with zero-floor underflow guards. Self-voting (`like`/`dislike` on own content) is rejected, while self-bookmarking is allowed and records zero reputation.

## Moderation

Posts and comments share `BlogContentStatus` (`active`, `pending_moderation`, `flagged`, `spam`). Flags identify a user, target (`post` or `comment`), reason, and optional notes, block suspended actors (`BlogParticipationGuard`), prevent duplicate unresolved flags by the same user on the same target under transactional row locking, require an existing target, and may be resolved. Configured profanity filtering (`moderation.auto_filter_profanity`), comment link limits, and quarantine thresholds prevent filtered or flagged content from remaining active and decrement active post comment counters when active comments are quarantined or edited into pending moderation; quarantine transitions only `active` targets to `flagged` without overwriting `pending_moderation` or `spam`. Unified moderation across posts and comments settles unresolved flags, keeps `comments_count` synchronized across transitions, and awards first-approval reputation (`post_published` for published posts when `first_published_awarded` is unset, `comment_approved` for comments when `approved_at === null`). Suspensions may be temporary or permanent and may be lifted idempotently.

Authorization is supplied by the host application. The package must not infer permission from an imported application model.

The canonical core abilities exposed by `BlogAbility` are:

<!-- generated:abilities -->
| Case | Identifier |
| --- | --- |
| `CategoryCreate` | `blog.category.create` |
| `CategoryUpdate` | `blog.category.update` |
| `CategoryDelete` | `blog.category.delete` |
| `CategoryPin` | `blog.category.pin` |
| `CategoryEnable` | `blog.category.enable` |
| `TagCreate` | `blog.tag.create` |
| `TagUpdate` | `blog.tag.update` |
| `TagDelete` | `blog.tag.delete` |
| `PostCreate` | `blog.post.create` |
| `PostUpdate` | `blog.post.update` |
| `PostDelete` | `blog.post.delete` |
| `PostPublish` | `blog.post.publish` |
| `PostPin` | `blog.post.pin` |
| `PostLock` | `blog.post.lock` |
| `PostEnable` | `blog.post.enable` |
| `PostReact` | `blog.post.react` |
| `PostFlag` | `blog.post.flag` |
| `PostModerate` | `blog.post.moderate` |
| `CommentCreate` | `blog.comment.create` |
| `CommentUpdate` | `blog.comment.update` |
| `CommentDelete` | `blog.comment.delete` |
| `CommentReact` | `blog.comment.react` |
| `CommentFlag` | `blog.comment.flag` |
| `CommentModerate` | `blog.comment.moderate` |
| `UserSuspend` | `blog.user.suspend` |
<!-- /generated:abilities -->

Reaction authorization is explicit through `blog.post.react` and `blog.comment.react`; these abilities cover like, dislike, and bookmark toggles. Flagging and moderation are explicit through `blog.post.flag`/`blog.post.moderate` and `blog.comment.flag`/`blog.comment.moderate`.

Ability identifiers are package-owned and are not renamed by consuming applications.

Blog defines a canonical ability catalog in package-owned code. Ability identifiers are namespaced, stable, and part of the public contract. Consuming applications map those identifiers to their own roles and assignments; they do not rename or redefine Blog abilities. The `BlogAbility` enum is the discovery mechanism. Configuration may contain descriptive metadata or feature settings, but is not authoritative for the identifiers.

Core abilities are never stored in `blog_custom_abilities`. The optional table contains only consuming-application abilities under the `app.blog.*` namespace. The `blog:abilities` command may publish the migration and the `CustomBlogAbility` model. The generated migration includes a unique key index and a case-sensitive `CHECK` constraint enforcing a non-empty lowercase `app.blog._%` prefix across PostgreSQL and MySQL/MariaDB without altering host column collation.

## Reputation

When enabled, named events append configured point entries to the immutable ledger. Positive non-reversal awards are subject to the configured daily cap. Ledger entries track an optional `actor_id` (such as a voter). Repeatable transition pairs (`like_received`/`like_removed`, `dislike_received`/`dislike_removed`, `like_given`/`like_given_removed`) evaluate the latest ledger entry per `(user_id, actor_id, reference_type, reference_id)` across both forward awards and reversals (`BlogReputationPolicyService`) so multiple voters award points independently, toggling restores net reputation cleanly, and duplicate one-shot reversals are ignored. Reversals write new append-only entries negating the exact previously awarded points (skipping zero-capped awards) and never consume or fail against the daily cap. Liking content awards `reputation.points.like_given` to the voter subject to the daily cap and exact reversal on unlike or switch to dislike.

## Queries

Queries return categories, tags, published posts, post details, author draft/scheduled/published posts, moderation candidates, related/trending/popular/search results, bookmarks, reputation history, leaderboard entries, active suspensions, and slug redirects as described by API.md. Filtering, ordering, pagination, ranking formulas, batch author resolution (`BlogAuthorContract::resolveAuthors()` invoked at most once per non-empty query result set), Markdown rendering (`body_html`), reading-time computation (`reading_time_minutes`), and serialization are public behavior and must be tested against their documented signatures.

`GetBlogCategoriesQuery` returns `BlogCategoryData` results ordered pinned-first, then sort order and name, with `posts_count` reflecting publicly visible posts, excluding disabled categories unless requested.

`GetBlogTagsQuery` returns `BlogTagData` results ordered by publicly visible `posts_count` descending and name ascending, with an optional limit.

`GetPublishedBlogPostsQuery` returns paginated `LengthAwarePaginator` `BlogPostData` results for publicly visible posts ordered with pinned posts first (`is_pinned`). It supports optional category ID, tag slug, and `latest`, `oldest`, `popular`, and `most_commented` sort modes, mapping category, tags, featured image URL/srcset, computed `reading_time_minutes`, rendered `body_html`, and batch-resolved author metadata into each item.

`GetBlogPostBySlugQuery` returns `BlogPostDetailData` for a publicly visible post matching an exact slug (with full post metadata, featured image URL/srcset, computed reading time, sorted active comments in `oldest`, `newest`, or `votes` order, single-batch author resolution, and optional viewer vote/bookmark state) or `null` when missing, disabled, draft, scheduled, or non-active.

`GetAuthorPostsQuery` returns paginated `LengthAwarePaginator` `BlogPostData` results scoped strictly to the given `$authorId` and filtered by `$state` (`draft`, `scheduled`, `published`, or `all`, returning an empty paginator for unsupported states), backing author draft and editorial management views.

`GetPopularBlogPostsQuery` returns `BlogPostData` results for publicly visible posts ordered by likes descending, views descending, and `published_at` descending, applying its positive result limit.

`GetTrendingBlogPostsQuery` considers publicly visible posts published within the configured lookback window, ranks them using the configured gravity decay and view weight across non-negative elapsed hours together with likes, comments, and views, applies its positive result limit, and returns `BlogPostData`.

`GetRelatedBlogPostsQuery` excludes the current post, returns publicly visible posts from the same category or sharing at least one tag, orders them newest-first, applies its positive result limit, and returns `BlogPostData`.

`SearchBlogPostsQuery` trims and lowercases the search term, returns an empty paginator immediately for empty or whitespace-only inputs, escapes SQL `LIKE` wildcards (`!`, `%`, `_` with `ESCAPE '!'`), matches the escaped substring across publicly visible post titles, excerpts, bodies, tag names, and active comment bodies, orders matches newest-first, and returns paginated `LengthAwarePaginator` `BlogPostData` results.

`GetPendingModerationQueueQuery` aggregates posts and comments with `pending_moderation` or `flagged` status or unresolved flags (optionally filtered by a single type or array of types from `'post'` and `'comment'`, returning an empty paginator for an empty array), orders the queue newest-first, resolves page authors in a single batch and unresolved flags per target, renders Markdown HTML, and returns paginated `LengthAwarePaginator` `BlogModerationItemData` results.

`GetUserBookmarksQuery` returns paginated `LengthAwarePaginator` `BlogBookmarkData` results for bookmarks targeting publicly visible posts and active comments, newest-first.

`GetUserReputationHistoryQuery` returns paginated `LengthAwarePaginator` `BlogReputationEntryData` results for a user's ledger entries newest-first with single-batch actor resolution.

`GetBlogLeaderboardQuery` groups immutable reputation entries by user, supports `all_time`, `week`, and `month` periods, orders by summed points descending, includes activity counts, applies its positive result limit, and returns `BlogLeaderboardData`.

`GetActiveSuspensionsQuery` returns paginated `LengthAwarePaginator` `BlogUserSuspensionData` results for active permanent and future-dated suspensions newest-first with single-batch `BlogAuthorContract` resolution.

`ResolveBlogSlugRedirectQuery` resolves retired category, tag, and post slugs stored in `blog_slug_redirects` (`BlogSlugRedirect`) to single-hop HTTP `301` `BlogSlugRedirectData` targets using the configured `blog.screens.prefix`, enforcing public visibility unless `$onlyPublic` is `false` and guarding against self-redirect loops and unknown entity types.

Data objects separate input payloads from read projections. `*Input` classes extend `Studeo\Blog\Support\InputData`, protect their constructors, accept validated payloads via `fromValidated(array $payload)`, and omit validation rules. Format-only Laravel validation rules live in dedicated `Studeo\Blog\Rules\` classes exposing static `rules(): array` without database `exists` or `unique` lookups, and `CustomBlogAbilityService` delegates its format validation to `CustomAbilityRules`. `*Data` classes extend `Studeo\Blog\Support\OutputData`, omit `rules()`, and expose static factory mappings (`fromModel()` or `fromTarget()`) for persisted categories, tags, posts, post details, comments, moderation queue items/flags, bookmarks, reputation ledger entries, uploaded images, and active suspensions. `BlogPostDetailData::fromModel()` requires an eager-loaded category so detail serialization never triggers lazy-load N+1 queries. `toArray()` recursively converts nested data objects inside arrays (`OutputData::toArray()` normalizes keys to `snake_case`), and `jsonSerialize()` delegates to `toArray()`.

## Events and exceptions

Mutating actions dispatch `final readonly` scalar/enum domain events under `Studeo\Blog\Events\` via `DB::afterCommit()`, ensuring events never fire when an enclosing database transaction rolls back or when an idempotent/no-op branch performs no change.

<!-- generated:events -->
| Event | Constructor properties |
| --- | --- |
| `BlogCategoryDeleted` | `int $categoryId, string $slug, string $actorId` |
| `BlogCategoryEnabledToggled` | `int $categoryId, string $actorId, bool $isEnabled` |
| `BlogCategoryPinned` | `int $categoryId, string $actorId, bool $isPinned` |
| `BlogCategorySaved` | `int $categoryId, string $slug, string $actorId, bool $isCreated` |
| `BlogCommentCreated` | `int $commentId, int $postId, string $authorId, BlogContentStatus $status` |
| `BlogCommentDeleted` | `int $commentId, int $postId, string $authorId, string $actorId` |
| `BlogCommentUpdated` | `int $commentId, int $postId, string $actorId, BlogContentStatus $status` |
| `BlogContentFlagged` | `int $flagId, string $userId, string $flaggableType, int $flaggableId, BlogFlagReason $reason, bool $quarantined` |
| `BlogContentModerated` | `string $contentType, int $contentId, int $postId, string $actorId, BlogContentStatus $previousStatus, BlogContentStatus $status` |
| `BlogImageUploaded` | `int $imageId, string $userId, string $directory, string $preset, int $width, int $height` |
| `BlogPostCreated` | `int $postId, int $categoryId, string $authorId, BlogContentStatus $status, ?string $publishedAt` |
| `BlogPostDeleted` | `int $postId, int $categoryId, string $authorId, string $actorId` |
| `BlogPostEnabledToggled` | `int $postId, string $actorId, bool $isEnabled` |
| `BlogPostLocked` | `int $postId, string $actorId, bool $isLocked` |
| `BlogPostPinned` | `int $postId, string $actorId, bool $isPinned` |
| `BlogPostPublished` | `int $postId, string $actorId, string $publishedAt` |
| `BlogPostUnpublished` | `int $postId, string $actorId` |
| `BlogPostUpdated` | `int $postId, int $categoryId, string $actorId, BlogContentStatus $status` |
| `BlogReactionToggled` | `string $userId, string $reactableType, int $reactableId, BlogReactionType $type, string $scope, string $action` |
| `BlogReputationAwarded` | `int $ledgerId, string $userId, ?string $actorId, int $points, string $action, ?string $referenceType, ?int $referenceId` |
| `BlogTagDeleted` | `int $tagId, string $slug, string $actorId` |
| `BlogTagSaved` | `int $tagId, string $slug, string $actorId, bool $isCreated` |
| `BlogUserSuspended` | `int $suspensionId, string $userId, string $actorId, string $reason, ?string $suspendedUntil` |
| `BlogUserUnsuspended` | `string $userId, string $actorId` |
<!-- /generated:events -->

Domain rule failures throw typed `final` subclasses of `abstract Studeo\Blog\Exceptions\BlogException` (which extends `DomainException`), replacing raw `DomainException` and `firstOrFail()` target-missing failures in mutating actions. Host authorization denials via `BlogAuthorizer` continue throwing `Illuminate\Auth\Access\AuthorizationException`.

## SEO and share cards

`BlogSeoService` delegates canonical URL normalization, `RobotsDirective` resolution, Markdown plain-text excerpt extraction, JSON-LD construction/serialization, fail-closed privacy enforcement, and optional PNG share-card image generation to `studeo/seo` while preserving Blog's headless boundary (optional frontends own `<meta>`, `<link rel="canonical">`, and JSON-LD `<script>` tag rendering).

- **Base URL and screen prefix:** Canonical URLs resolve `blog.seo.base_url` -> `seo.base_url` -> `app.url`, and combine it with the normalized `blog.screens.prefix` (defaulting to `/blog`, supporting `/` for root mounting).
- **Canonical URLs and robots:** Post URLs canonicalize to `{base}{prefix}/posts/{slug}` (stripping tracking parameters, `comment_sort`, and fragment anchors `#comment-{id}`, while share URLs retain optional deep-link fragments). Public index, category, tag, and leaderboard listings drop default query parameters (first page, default sort/period, empty filters), retain self-referencing canonicals for unfiltered subsequent pages, and emit `noindex, follow` toward the clean base URL when filtered or sorted. Search canonicalizes to `{base}{prefix}/search` with `noindex, nofollow` and zero JSON-LD. Auth-only screens emit `noindex, nofollow` with zero public metadata.
- **Structured data and share cards:** Public posts emit `BlogPosting` (using explicit `excerpt` override when present or derived plain text otherwise, featured image URL or OG fallback, tags, non-PII author names) and `BreadcrumbList` JSON-LD encoded safely against XSS (`serializeJsonLd()`), Open Graph (`article`) and Twitter Card tags, and in-app share-card payloads (`forPostShareCard()`) supporting post and active comment (`#comment-{id}`) targets as well as `Studeo\Seo\Data\ShareCardImageData` rendering via `Studeo\Seo\Services\OgImageGenerator`.
- **Fail-closed privacy:** Whenever `blog.guest_access.allow_reading` is `false`, or when a category, post, or deep-linked comment target is disabled, draft, scheduled, or non-active, Blog emits `noindex, nofollow`, omits JSON-LD, scrubs titles, descriptions, excerpts, eyebrows, authors, tags, stats, and fallback image URLs, and never triggers OG image generation or author lookups.

## Screens

`Studeo\Blog\Screens` defines the canonical screen metadata map shared across optional frontend integrations for parity without registering web routes or views in core. `Screens::prefix()` reads and normalizes `blog.screens.prefix` (default `/blog`), and `Screens::pathFor()` builds parameter-substituted paths; both reject URI schemes, dot-segment traversal (`.` / `..`), query or fragment markers, backslashes, and control characters (`InvalidArgumentException`). Read screens (`index`, `category`, `tag`, `search`, `post.show`, `leaderboard`) allow guest access only when `blog.guest_access.allow_reading` is `true`; authoring, draft, bookmark, moderation, and taxonomy-management screens (`post.create`, `post.edit`, `drafts`, `bookmarks`, `moderation`, `categories.manage`, `tags.manage`) always require authentication.

<!-- generated:screens -->
| Key | Route name | Path | Requires | Then |
| --- | --- | --- | --- | --- |
| `index` | `blog.screens.index` | `/blog` | read | - |
| `category` | `blog.screens.category` | `/blog/categories/{category}` | read | - |
| `tag` | `blog.screens.tag` | `/blog/tags/{tag}` | read | - |
| `search` | `blog.screens.search` | `/blog/search` | read | - |
| `post.show` | `blog.screens.post.show` | `/blog/posts/{post}` | read | `destroy=index` |
| `leaderboard` | `blog.screens.leaderboard` | `/blog/leaderboard` | read | - |
| `post.create` | `blog.screens.post.create` | `/blog/posts/create` | auth | `store=post.show` |
| `post.edit` | `blog.screens.post.edit` | `/blog/posts/{post}/edit` | auth | `update=post.show, destroy=index` |
| `drafts` | `blog.screens.drafts` | `/blog/drafts` | auth | - |
| `bookmarks` | `blog.screens.bookmarks` | `/blog/bookmarks` | auth | - |
| `moderation` | `blog.screens.moderation` | `/blog/moderation` | auth | - |
| `categories.manage` | `blog.screens.categories.manage` | `/blog/manage/categories` | auth | - |
| `tags.manage` | `blog.screens.tags.manage` | `/blog/manage/tags` | auth | - |
<!-- /generated:screens -->

## Optional HTTP API and guest access

Opt-in JSON HTTP routes are disabled by default (`blog.routes.enabled = false`) and may also be suppressed programmatically before provider boot via `Blog::ignoreRoutes()`. When enabled, routes are mounted under `blog.routes.prefix` (`api/blog` by default) with `blog.routes.middleware`, `EnsureBlogJsonResponse` (forcing JSON negotiation), and `SubstituteBindings`.

- `BlogActorResolver` resolves the current scalar actor ID from incoming HTTP requests (defaulting via `bindIf` to `DefaultBlogActorResolver`, which reads `Authenticatable::getAuthIdentifier()` without importing any host User model).
- `BlogGuestAccessService` enforces `blog.guest_access.*` (`allow_reading` defaults to `true`, gating guest access to public read endpoints with HTTP `401` JSON when `false`), while unconditionally forbidding guest voting, bookmarking, posting, commenting, flagging, moderation, and actor-scoped discovery endpoints (`401` JSON regardless of `guest_access.allow_voting` or `guest_access.allow_posting`).
- Request bodies never override caller identity or moderation status: controllers inject `author_id`/`user_id` from `BlogActorResolver`, `SavePostRequest` excludes `author_id`, `is_pinned`, and `is_locked`, `DiscoveryController::posts()` scopes `/me/posts` strictly to the resolved actor ID, `ModerationController::queue()` scopes requests to the actor's granted `PostModerate`/`CommentModerate` abilities, and HTTP write/state responses hydrate rendered `body_html` and featured image URLs. `BlogExceptionResponder` maps `BlogContentNotFoundException` to `404`, `UserSuspendedException` to `403`, `DuplicateFlagException` to `409`, and remaining `BlogException` subclasses to `422` (`AuthorizationException` returns `403`).

<!-- generated:routes -->
| Method | Path | Route Name |
| --- | --- | --- |
| `DELETE` | `/api/blog/categories/{category}` | `blog.api.categories.destroy` |
| `PATCH` | `/api/blog/categories/{category}/enabled` | `blog.api.categories.enabled` |
| `GET` | `/api/blog/categories` | `blog.api.categories.index` |
| `PATCH` | `/api/blog/categories/{category}/pin` | `blog.api.categories.pin` |
| `POST` | `/api/blog/categories` | `blog.api.categories.store` |
| `PUT` | `/api/blog/categories/{category}` | `blog.api.categories.update` |
| `DELETE` | `/api/blog/comments/{comment}` | `blog.api.comments.destroy` |
| `POST` | `/api/blog/comments` | `blog.api.comments.store` |
| `PUT` | `/api/blog/comments/{comment}` | `blog.api.comments.update` |
| `POST` | `/api/blog/flags` | `blog.api.flags.store` |
| `POST` | `/api/blog/images` | `blog.api.images.store` |
| `GET` | `/api/blog/leaderboard` | `blog.api.leaderboard.index` |
| `GET` | `/api/blog/me/bookmarks` | `blog.api.me.bookmarks` |
| `GET` | `/api/blog/me/posts` | `blog.api.me.posts` |
| `GET` | `/api/blog/me/reputation` | `blog.api.me.reputation` |
| `PATCH` | `/api/blog/moderation/{type}/{id}` | `blog.api.moderation.moderate` |
| `GET` | `/api/blog/moderation/queue` | `blog.api.moderation.queue` |
| `DELETE` | `/api/blog/posts/{post}` | `blog.api.posts.destroy` |
| `PATCH` | `/api/blog/posts/{post}/enabled` | `blog.api.posts.enabled` |
| `GET` | `/api/blog/posts` | `blog.api.posts.index` |
| `PATCH` | `/api/blog/posts/{post}/lock` | `blog.api.posts.lock` |
| `PATCH` | `/api/blog/posts/{post}/pin` | `blog.api.posts.pin` |
| `GET` | `/api/blog/posts/popular` | `blog.api.posts.popular` |
| `PATCH` | `/api/blog/posts/{post}/publish` | `blog.api.posts.publish` |
| `GET` | `/api/blog/posts/{slug}/related` | `blog.api.posts.related` |
| `GET` | `/api/blog/posts/search` | `blog.api.posts.search` |
| `GET` | `/api/blog/posts/{slug}` | `blog.api.posts.show` |
| `POST` | `/api/blog/posts` | `blog.api.posts.store` |
| `GET` | `/api/blog/posts/trending` | `blog.api.posts.trending` |
| `PATCH` | `/api/blog/posts/{post}/unpublish` | `blog.api.posts.unpublish` |
| `PUT` | `/api/blog/posts/{post}` | `blog.api.posts.update` |
| `POST` | `/api/blog/reactions` | `blog.api.reactions.toggle` |
| `DELETE` | `/api/blog/suspensions/{userId}` | `blog.api.suspensions.destroy` |
| `GET` | `/api/blog/suspensions` | `blog.api.suspensions.index` |
| `POST` | `/api/blog/suspensions` | `blog.api.suspensions.store` |
| `DELETE` | `/api/blog/tags/{tag}` | `blog.api.tags.destroy` |
| `GET` | `/api/blog/tags` | `blog.api.tags.index` |
| `POST` | `/api/blog/tags` | `blog.api.tags.store` |
| `PUT` | `/api/blog/tags/{tag}` | `blog.api.tags.update` |
<!-- /generated:routes -->

## Installer and configuration

The package configuration controls table naming, reputation enablement and points, moderation filtering and thresholds, guest access settings, search weights, opt-in HTTP API routing, screen path prefixes (`screens.prefix`), SEO overrides (`seo.*`), and image upload behavior (`images.*`).

`Studeo\Blog\BlogServiceProvider` merges the package configuration, binds via `bindIf` the fail-closed default `BlogAuthorizer`, `NullBlogAuthorResolver` for `BlogAuthorContract`, `CommonMarkBlogMarkdownRenderer` for `BlogMarkdownRenderer`, and `DefaultBlogActorResolver` for `BlogActorResolver`, loads the package migrations, registers `blog:abilities` and `blog:install`, and publishes configuration and migrations under the `blog-config` and `blog-migrations` tags. `blog:install` refuses production execution and unknown `--frontend` values, publishes `blog-config` and `blog-migrations` idempotently (respecting `--force`), optionally runs `blog:abilities` (`--abilities`), and displays next-step instructions using `Support\FrontendCatalogue` without running `composer require` or shipping views.

<!-- generated:config-keys -->
| Config Key | Type | Default |
| --- | --- | --- |
| `table_prefix` | `string` | `'blog_'` |
| `tables.categories` | `string` | `'categories'` |
| `tables.tags` | `string` | `'tags'` |
| `tables.posts` | `string` | `'posts'` |
| `tables.post_tag` | `string` | `'post_tag'` |
| `tables.comments` | `string` | `'comments'` |
| `tables.reactions` | `string` | `'reactions'` |
| `tables.flags` | `string` | `'flags'` |
| `tables.reputation_ledgers` | `string` | `'reputation_ledgers'` |
| `tables.user_suspensions` | `string` | `'user_suspensions'` |
| `tables.custom_abilities` | `string` | `'custom_abilities'` |
| `tables.slug_redirects` | `string` | `'slug_redirects'` |
| `tables.images` | `string` | `'images'` |
| `reputation.enabled` | `bool` | `true` |
| `reputation.points.post_published` | `int` | `50` |
| `reputation.points.comment_approved` | `int` | `10` |
| `reputation.points.like_received` | `int` | `5` |
| `reputation.points.dislike_received` | `int` | `-2` |
| `reputation.points.like_given` | `int` | `1` |
| `reputation.daily_cap` | `int` | `100` |
| `moderation.auto_filter_profanity` | `bool` | `true` |
| `moderation.banned_words_file` | `string` | `'resources/banned_words.txt'` |
| `moderation.banned_keywords` | `array` | `['abuse', 'viagra', 'casino', 'free-crypto', 'scam', 'warez', 'porn']` |
| `moderation.max_links_per_comment` | `int` | `2` |
| `moderation.flag_threshold_for_quarantine` | `int` | `3` |
| `guest_access.allow_reading` | `bool` | `true` |
| `guest_access.allow_voting` | `bool` | `false` |
| `guest_access.allow_posting` | `bool` | `false` |
| `search.trending_gravity_decay` | `float` | `1.5` |
| `search.popular_views_weight` | `float` | `0.1` |
| `routes.enabled` | `bool` | `false` |
| `routes.prefix` | `string` | `'api/blog'` |
| `routes.middleware` | `array` | `['api']` |
| `screens.prefix` | `string` | `'/blog'` |
| `seo.base_url` | `null` | `null` |
| `seo.site_name` | `null` | `null` |
| `seo.brand_name` | `null` | `null` |
| `seo.theme` | `null` | `null` |
| `seo.accent_color` | `null` | `null` |
| `seo.fallback_image_url` | `null` | `null` |
| `seo.twitter_site` | `null` | `null` |
| `images.enabled` | `bool` | `true` |
| `images.preset` | `string` | `'image'` |
| `images.orphan_ttl_hours` | `int` | `24` |
<!-- /generated:config-keys -->

## Authorization integration

`BlogAuthorizer` is implemented by the consuming application and resolved through the Laravel container; the default binding fails closed (`DenyAllBlogAuthorizer`) until the consuming application binds an implementation. Its implementation may delegate to Identity or another authorization system. `BlogAuthorizationContext` contains the scalar actor ID, canonical ability, and optional subject. A generated adapter must fail closed until configured.

`CustomBlogAbilityService` is the supported application-level write path for custom ability creation and metadata updates, and custom ability keys are immutable after creation. Controllers, commands, actions, and importers use the service. Model events delegate to its validation. Raw SQL bypasses application validation and must rely on database constraints and explicitly invalidate or rebuild `BlogAbilityCatalog`. The catalog caches only core and enabled custom ability keys, never roles or actor-specific decisions; it falls back to core enum keys when `blog_custom_abilities` has not been installed and fails closed on disabled or unknown keys.

Database `CHECK` constraints and triggers vary by database engine and version. README.md documents verifying target database settings against engines that silently ignore or disable `CHECK` enforcement. Trigger recipes are optional database-specific hardening.

## Content integration

Blog does not own generic CMS entities. Structured content belongs to the optional `studeo/content` package (`ContentDocument → ContentSection → ContentArticle → ContentBlock`). Simple Markdown authoring remains permanently supported, and `studeo/blog` carries zero dependency on `studeo/content`.

## Compatibility

The public namespace is `Studeo\\Blog\\`. Composer autoloading, class declarations, tests, and provider registration use this namespace consistently. Blog supports PostgreSQL and MySQL, resolves configurable table names through `blog.table_prefix` and `blog.tables`, derives bounded portable index and constraint names via `Studeo\Blog\Support\Tables`, and refuses in its test bootstrap to run against non-local hosts or database names not ending in `_test`.
