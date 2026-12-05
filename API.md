# API

What a consumer of studeo/blog can call. Observable behavior is specified in SPEC.md.

<!-- generated:contents -->
- [Namespace](#namespace)
- [Public components](#public-components)
  - [Actions](#actions)
  - [Queries](#queries)
  - [Models](#models)
  - [Data objects](#data-objects)
  - [Enums](#enums)
  - [Contracts](#contracts)
  - [Services](#services)
  - [Commands](#commands)
  - [Events](#events)
  - [Exceptions](#exceptions)
  - [Validation rules](#validation-rules)
  - [Screens](#screens)
  - [SEO and share cards](#seo-and-share-cards)
  - [HTTP API](#http-api)
  - [Frontend catalogue](#frontend-catalogue)
  - [Authorization](#authorization)
  - [Identity and content integration](#identity-and-content-integration)
- [Laravel integration](#laravel-integration)
- [Configuration](#configuration)
- [Stability](#stability)
<!-- /generated:contents -->

## Namespace

The public namespace is `Studeo\\Blog\\`. The package Composer autoload and Laravel provider use this namespace consistently.

## Public components

### Actions

`SaveBlogCategoryAction`, `DeleteBlogCategoryAction`, `PinBlogCategoryAction`, `ToggleBlogCategoryEnabledAction`, `SaveBlogTagAction`, `DeleteBlogTagAction`, `CreateBlogPostAction`, `UpdateBlogPostAction`, `DeleteBlogPostAction`, `PublishBlogPostAction`, `UnpublishBlogPostAction`, `PinBlogPostAction`, `LockBlogPostAction`, `ToggleBlogPostEnabledAction`, `RecordBlogPostViewAction`, `CreateBlogCommentAction`, `UpdateBlogCommentAction`, `DeleteBlogCommentAction`, `ToggleBlogReactionAction`, `FlagBlogContentAction`, `ModerateBlogContentAction`, `SuspendBlogUserAction`, `UnsuspendBlogUserAction`, `UploadBlogImageAction`, `PruneOrphanedBlogImagesAction`, and `AwardBlogReputationPointsAction` perform domain mutations.

`SaveBlogCategoryAction` requires an explicit scalar actor ID, enforces `BlogAbility::CategoryCreate` or `BlogAbility::CategoryUpdate`, and normalizes slugs safely. `DeleteBlogCategoryAction`, `PinBlogCategoryAction`, and `ToggleBlogCategoryEnabledAction` enforce `BlogAbility::CategoryDelete`, `BlogAbility::CategoryPin`, and `BlogAbility::CategoryEnable` respectively (with polymorphic, redirect, and attached-image cleanup via `BlogContentCleanupService` on deletion and idempotent state no-ops). `SaveBlogTagAction` and `DeleteBlogTagAction` enforce `BlogAbility::TagCreate`, `BlogAbility::TagUpdate`, or `BlogAbility::TagDelete` and normalize tag slugs safely.

`CreateBlogPostAction` checks `BlogParticipationGuard`, verifies category existence (`BlogContentNotFoundException::category()`), enforces `BlogAbility::PostPublish`, `BlogAbility::PostPin`, and `BlogAbility::PostLock` when requested, validates featured-image ownership, applies profanity moderation without comment link limits, reconciles featured and inline images (`BlogImageAttachmentService`), synchronizes tags, and awards `post_published` once when first published as `Active`. `UpdateBlogPostAction` enforces `BlogAbility::PostUpdate`, checks `BlogParticipationGuard`, verifies category existence and image ownership, preserves existing `author_id`, `published_at`, `is_pinned`, and `is_locked` flags, re-applies profanity filtering across title/excerpt/body edits, reconciles images, and synchronizes tags including empty arrays. `PublishBlogPostAction`, `UnpublishBlogPostAction`, `PinBlogPostAction`, `LockBlogPostAction`, `ToggleBlogPostEnabledAction`, and `DeleteBlogPostAction` enforce `BlogAbility::PostPublish`, `BlogAbility::PostPin`, `BlogAbility::PostLock`, `BlogAbility::PostEnable`, and `BlogAbility::PostDelete` respectively (with exact recorded `post_published` reversal and cleanup on deletion).

`CreateBlogCommentAction`, `UpdateBlogCommentAction`, and `DeleteBlogCommentAction` enforce `BlogAbility::CommentCreate`, `BlogAbility::CommentUpdate`, and `BlogAbility::CommentDelete` on open posts (`PostLockedException` when locked, `BlogParticipationGuard` when suspended), filter profanity and configured comment link limits into `PendingModeration`, maintain active `comments_count`, and reverse recorded `comment_approved` points and clean up polymorphic reactions/flags on deletion.

`ToggleBlogReactionAction`, `FlagBlogContentAction`, `ModerateBlogContentAction`, `SuspendBlogUserAction`, `UnsuspendBlogUserAction`, `UploadBlogImageAction`, `PruneOrphanedBlogImagesAction`, `RecordBlogPostViewAction`, and `AwardBlogReputationPointsAction` enforce their respective `BlogAbility` checks (with `RecordBlogPostViewAction`, `PruneOrphanedBlogImagesAction`, and `AwardBlogReputationPointsAction` marked with `Studeo\Blog\Support\PublicAction`), dispatch `final readonly` scalar/enum events post-commit via `DB::afterCommit()`, suppress dispatch on transaction rollbacks and idempotent no-ops, and throw typed `BlogException` subclasses for domain rule violations rather than raw `DomainException` or `ModelNotFoundException` (`firstOrFail()`).

<!-- generated:actions -->
| Action | Call | Callable without an actor |
| --- | --- | --- |
| `AwardBlogReputationPointsAction` | `__invoke(BlogReputationPointInput $data): ?BlogReputationLedger` | Internal reputation ledger accounting invoked by authorized domain actions. |
| `CreateBlogCommentAction` | `__invoke(BlogCommentInput $data): BlogComment` | - |
| `CreateBlogPostAction` | `__invoke(BlogPostInput $data): BlogPost` | - |
| `DeleteBlogCategoryAction` | `__invoke(BlogCategory $category, string $actorId): bool` | - |
| `DeleteBlogCommentAction` | `__invoke(BlogComment $comment, string $actorId): bool` | - |
| `DeleteBlogPostAction` | `__invoke(BlogPost $post, string $actorId): bool` | - |
| `DeleteBlogTagAction` | `__invoke(BlogTag $tag, string $actorId): bool` | - |
| `FlagBlogContentAction` | `__invoke(BlogFlagInput $data): BlogFlag` | - |
| `LockBlogPostAction` | `__invoke(BlogPost $post, string $actorId, bool $lock = true): BlogPost` | - |
| `ModerateBlogContentAction` | `__invoke(BlogPost\|BlogComment $content, BlogContentStatus $status, string $actorId): BlogPost\|BlogComment` | - |
| `PinBlogCategoryAction` | `__invoke(BlogCategory $category, string $actorId, bool $pinned = true): BlogCategory` | - |
| `PinBlogPostAction` | `__invoke(BlogPost $post, string $actorId, bool $pinned = true): BlogPost` | - |
| `PruneOrphanedBlogImagesAction` | `__invoke(?int $olderThanHours = null): int` | Prunes unattached uploaded blog images past the configured orphan TTL. |
| `PublishBlogPostAction` | `__invoke(BlogPost $post, string $actorId, Carbon\|string\|null $publishedAt = null): BlogPost` | - |
| `RecordBlogPostViewAction` | `__invoke(BlogPost\|int $post): void` | Records anonymous blog post view counts without a host actor. |
| `SaveBlogCategoryAction` | `__invoke(BlogCategoryInput $data, string $actorId, ?BlogCategory $category = null): BlogCategory` | - |
| `SaveBlogTagAction` | `__invoke(BlogTagInput $data, string $actorId, ?BlogTag $tag = null): BlogTag` | - |
| `SuspendBlogUserAction` | `__invoke(string $userId, string $reason, string $actorId, Carbon\|string\|null $until = null): BlogUserSuspension` | - |
| `ToggleBlogCategoryEnabledAction` | `__invoke(BlogCategory $category, string $actorId, bool $enabled = true): BlogCategory` | - |
| `ToggleBlogPostEnabledAction` | `__invoke(BlogPost $post, string $actorId, bool $enabled = true): BlogPost` | - |
| `ToggleBlogReactionAction` | `__invoke(BlogReactionInput $data): BlogReactionResultData` | - |
| `UnpublishBlogPostAction` | `__invoke(BlogPost $post, string $actorId): BlogPost` | - |
| `UnsuspendBlogUserAction` | `__invoke(string $userId, string $actorId): bool` | - |
| `UpdateBlogCommentAction` | `__invoke(BlogComment $comment, string $body, string $actorId): BlogComment` | - |
| `UpdateBlogPostAction` | `__invoke(BlogPost $post, BlogPostInput $data, string $actorId): BlogPost` | - |
| `UploadBlogImageAction` | `__invoke(SplFileInfo\|string $source, string $actorId): BlogUploadedImageData` | - |
<!-- /generated:actions -->

### Queries

`GetBlogCategoriesQuery`, `GetBlogTagsQuery`, `GetPublishedBlogPostsQuery`, `GetBlogPostBySlugQuery`, `GetAuthorPostsQuery`, `GetPopularBlogPostsQuery`, `GetTrendingBlogPostsQuery`, `GetRelatedBlogPostsQuery`, `SearchBlogPostsQuery`, `GetPendingModerationQueueQuery`, `GetUserBookmarksQuery`, `GetUserReputationHistoryQuery`, `GetBlogLeaderboardQuery`, `GetActiveSuspensionsQuery`, and `ResolveBlogSlugRedirectQuery` perform reads. Public listing and post queries enforce enabled-category, enabled-post, active-status, and published-timestamp visibility (`publiclyVisible()`), resolve author metadata in at most a single batch via `BlogAuthorContract::resolveAuthors()`, compute reading time (`reading_time_minutes`), resolve featured images, and hydrate sanitized `body_html`.

<!-- generated:queries -->
| Query | Call |
| --- | --- |
| `GetActiveSuspensionsQuery` | `__invoke(int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetAuthorPostsQuery` | `__invoke(string $authorId, string $state = 'draft', int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetBlogCategoriesQuery` | `__invoke(bool $includeDisabled = false): Collection` |
| `GetBlogLeaderboardQuery` | `__invoke(string $period = 'all_time', int $limit = 10): Collection` |
| `GetBlogPostBySlugQuery` | `__invoke(string $slug, ?string $viewerId = null, string $commentSort = 'oldest'): ?BlogPostDetailData` |
| `GetBlogTagsQuery` | `__invoke(?int $limit = null): Collection` |
| `GetPendingModerationQueueQuery` | `__invoke(array\|string\|null $type = null, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetPopularBlogPostsQuery` | `__invoke(int $limit = 5): Collection` |
| `GetPublishedBlogPostsQuery` | `__invoke(?int $categoryId = null, ?string $tagSlug = null, string $sort = 'latest', int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetRelatedBlogPostsQuery` | `__invoke(BlogPost $currentPost, int $limit = 4): Collection` |
| `GetTrendingBlogPostsQuery` | `__invoke(int $limit = 5): Collection` |
| `GetUserBookmarksQuery` | `__invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetUserReputationHistoryQuery` | `__invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `ResolveBlogSlugRedirectQuery` | `__invoke(BlogSlugEntityType\|string $entityType, string $oldSlug, bool $onlyPublic = true): ?BlogSlugRedirectData` |
| `SearchBlogPostsQuery` | `__invoke(string $term, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
<!-- /generated:queries -->

### Models

`BlogCategory`, `BlogTag`, `BlogPost`, `BlogComment`, `BlogReaction`, `BlogFlag`, `BlogReputationLedger`, `BlogUserSuspension`, `BlogSlugRedirect`, and `BlogImage` are the package's Eloquent entities. Comments are flat per post rather than nested, and posts reference a required `BlogCategory` and optional featured `BlogImage`.

```text
BlogCategory hasMany BlogPost
BlogPost belongsTo BlogCategory as category
BlogPost belongsTo BlogImage as featuredImage
BlogPost belongsToMany BlogTag as tags
BlogPost hasMany BlogComment as comments
BlogComment belongsTo BlogPost as post
```

Blog does not own generic CMS entities; optional structured content belongs to `studeo/content`.

### Data objects

Data transfer objects are split into explicit `InputData` and `OutputData` representations under `Studeo\Blog\Support\InputData` and `Studeo\Blog\Support\OutputData`.

Input objects (`BlogCategoryInput`, `BlogTagInput`, `BlogPostInput`, `BlogCommentInput`, `BlogReactionInput`, `BlogFlagInput`, and `BlogReputationPointInput`) are `final readonly` classes extending `InputData` with `protected __construct(...)` and `fromValidated(array $payload): self`, omitting validation rules (which live in `Studeo\Blog\Rules\`).

Output objects (`BlogAuthorData`, `BlogCategoryData`, `BlogTagData`, `BlogPostData`, `BlogPostDetailData`, `BlogCommentData`, `BlogModerationFlagData`, `BlogModerationItemData`, `BlogBookmarkData`, `BlogReputationEntryData`, `BlogLeaderboardData`, `BlogReactionResultData`, `BlogSlugRedirectData`, `BlogUploadedImageData`, and `BlogUserSuspensionData`) are `final readonly` classes extending `OutputData`. `BlogAuthorData` exposes typed non-PII author metadata (`id`, `name`, `?username`, `?avatar_url` without `email`). `BlogPostData` and `BlogPostDetailData` expose raw Markdown `body`, sanitized `body_html`, optional `excerpt`, featured image URL/srcset, computed `reading_time_minutes`, `?BlogAuthorData $author`, and optional viewer state. `BlogPostDetailData::fromModel()` requires an eager-loaded `category` relation. Both `InputData` and `OutputData` implement `Arrayable` and `JsonSerializable`; `OutputData::toArray()` converts keys to `snake_case` recursively across nested objects and arrays.

<!-- generated:data -->
| Data class | Kind | Properties |
| --- | --- | --- |
| `BlogAuthorData` | output | `string $id, string $name, ?string $username, ?string $avatar_url` |
| `BlogBookmarkData` | output | `int $reaction_id, string $reactable_type, int $reactable_id, int $post_id, string $post_title, string $post_slug, string $author_id, string $body, string $body_html, Carbon\|string\|null $bookmarked_at, ?BlogAuthorData $author` |
| `BlogCategoryData` | output | `string $name, ?string $slug, ?string $description, int $order, ?int $id, int $posts_count, bool $is_pinned, bool $is_enabled` |
| `BlogCategoryInput` | input | `string $name, ?string $slug, ?string $description, int $order` |
| `BlogCommentData` | output | `int $post_id, string $author_id, string $body, ?int $id, BlogContentStatus\|string $status, int $likes_count, int $dislikes_count, int $bookmarks_count, Carbon\|string\|null $approved_at, Carbon\|string\|null $created_at, Carbon\|string\|null $updated_at, string $body_html, ?BlogAuthorData $author, ?BlogReactionType $viewer_vote, bool $viewer_bookmarked` |
| `BlogCommentInput` | input | `int $post_id, string $author_id, string $body, BlogContentStatus\|string $status` |
| `BlogFlagInput` | input | `string $user_id, string $flaggable_type, int $flaggable_id, BlogFlagReason\|string $reason, ?string $notes` |
| `BlogLeaderboardData` | output | `string $user_id, int $total_points, int $activity_count, ?BlogAuthorData $author` |
| `BlogModerationFlagData` | output | `int $id, string $user_id, BlogFlagReason $reason, ?string $notes, Carbon\|string\|null $created_at` |
| `BlogModerationItemData` | output | `string $content_type, int $content_id, int $post_id, string $author_id, string $body, string $body_html, BlogContentStatus $status, int $unresolved_flags_count, array $flags, ?string $post_title, ?string $post_slug, Carbon\|string\|null $created_at, ?BlogAuthorData $author` |
| `BlogPostData` | output | `int $category_id, string $author_id, string $title, string $body, ?int $id, ?string $slug, ?string $excerpt, ?int $featured_image_id, ?string $featured_image_url, ?string $featured_image_srcset, array $tags, BlogContentStatus\|string $status, bool $is_enabled, bool $is_pinned, bool $is_locked, int $views_count, int $likes_count, int $dislikes_count, int $bookmarks_count, int $comments_count, int $reading_time_minutes, Carbon\|string\|null $published_at, Carbon\|string\|null $approved_at, Carbon\|string\|null $created_at, Carbon\|string\|null $updated_at, ?string $category_name, ?string $category_slug, string $body_html, ?BlogAuthorData $author, ?BlogReactionType $viewer_vote, bool $viewer_bookmarked` |
| `BlogPostDetailData` | output | `int $id, int $category_id, string $category_name, string $category_slug, string $author_id, string $title, string $slug, ?string $excerpt, string $body, string $body_html, ?int $featured_image_id, ?string $featured_image_url, ?string $featured_image_srcset, array $tags, BlogContentStatus\|string $status, bool $is_enabled, bool $is_pinned, bool $is_locked, int $views_count, int $likes_count, int $dislikes_count, int $bookmarks_count, int $comments_count, int $reading_time_minutes, Carbon\|string\|null $published_at, Carbon\|string\|null $approved_at, Carbon\|string\|null $created_at, Carbon\|string\|null $updated_at, ?BlogAuthorData $author, ?BlogReactionType $viewer_vote, bool $viewer_bookmarked, array $comments` |
| `BlogPostInput` | input | `int $category_id, string $author_id, string $title, string $body, ?string $slug, ?string $excerpt, ?int $featured_image_id, ?Carbon $published_at, array $tags, bool $is_pinned, bool $is_locked` |
| `BlogReactionInput` | input | `string $user_id, string $reactable_type, int $reactable_id, BlogReactionType\|string $type` |
| `BlogReactionResultData` | output | `string $action, ?BlogReaction $reaction` |
| `BlogReputationEntryData` | output | `int $id, string $user_id, ?string $actor_id, int $points, string $action, ?string $reference_type, ?int $reference_id, Carbon\|string\|null $created_at, ?BlogAuthorData $actor` |
| `BlogReputationPointInput` | input | `string $user_id, int $points, string $action, ?string $reference_type, ?int $reference_id, ?string $actor_id, bool $is_reversal` |
| `BlogSlugRedirectData` | output | `BlogSlugEntityType $entity_type, int $entity_id, string $old_slug, string $current_slug, string $target_path, int $status_code` |
| `BlogTagData` | output | `int $id, string $name, string $slug, int $posts_count` |
| `BlogTagInput` | input | `string $name, ?string $slug` |
| `BlogUploadedImageData` | output | `int $id, string $directory, string $url, string $srcset, int $width, int $height, string $preset` |
| `BlogUserSuspensionData` | output | `int $id, string $user_id, string $reason, Carbon\|string\|null $suspended_until, Carbon\|string\|null $created_at, ?BlogAuthorData $user` |
<!-- /generated:data -->

### Enums

`BlogReactionType`, `BlogContentStatus`, `BlogFlagReason`, `BlogAbility`, and `BlogSlugEntityType` are string-backed domain values. `BlogSlugEntityType` enumerates redirectable entities (`category`, `tag`, `post`). `BlogAbility` exposes stable, namespaced core authorization identifiers across categories, tags, posts, comments, and user suspensions.

<!-- generated:enums -->
| Enum | Case | Value |
| --- | --- | --- |
| `BlogAbility` | `CategoryCreate` | `blog.category.create` |
| `BlogAbility` | `CategoryUpdate` | `blog.category.update` |
| `BlogAbility` | `CategoryDelete` | `blog.category.delete` |
| `BlogAbility` | `CategoryPin` | `blog.category.pin` |
| `BlogAbility` | `CategoryEnable` | `blog.category.enable` |
| `BlogAbility` | `TagCreate` | `blog.tag.create` |
| `BlogAbility` | `TagUpdate` | `blog.tag.update` |
| `BlogAbility` | `TagDelete` | `blog.tag.delete` |
| `BlogAbility` | `PostCreate` | `blog.post.create` |
| `BlogAbility` | `PostUpdate` | `blog.post.update` |
| `BlogAbility` | `PostDelete` | `blog.post.delete` |
| `BlogAbility` | `PostPublish` | `blog.post.publish` |
| `BlogAbility` | `PostPin` | `blog.post.pin` |
| `BlogAbility` | `PostLock` | `blog.post.lock` |
| `BlogAbility` | `PostEnable` | `blog.post.enable` |
| `BlogAbility` | `PostReact` | `blog.post.react` |
| `BlogAbility` | `PostFlag` | `blog.post.flag` |
| `BlogAbility` | `PostModerate` | `blog.post.moderate` |
| `BlogAbility` | `CommentCreate` | `blog.comment.create` |
| `BlogAbility` | `CommentUpdate` | `blog.comment.update` |
| `BlogAbility` | `CommentDelete` | `blog.comment.delete` |
| `BlogAbility` | `CommentReact` | `blog.comment.react` |
| `BlogAbility` | `CommentFlag` | `blog.comment.flag` |
| `BlogAbility` | `CommentModerate` | `blog.comment.moderate` |
| `BlogAbility` | `UserSuspend` | `blog.user.suspend` |
| `BlogContentStatus` | `Active` | `active` |
| `BlogContentStatus` | `PendingModeration` | `pending_moderation` |
| `BlogContentStatus` | `Flagged` | `flagged` |
| `BlogContentStatus` | `Spam` | `spam` |
| `BlogFlagReason` | `Spam` | `spam` |
| `BlogFlagReason` | `Inappropriate` | `inappropriate` |
| `BlogFlagReason` | `Harassment` | `harassment` |
| `BlogFlagReason` | `OffTopic` | `off_topic` |
| `BlogReactionType` | `Like` | `like` |
| `BlogReactionType` | `Dislike` | `dislike` |
| `BlogReactionType` | `Bookmark` | `bookmark` |
| `BlogSlugEntityType` | `Category` | `category` |
| `BlogSlugEntityType` | `Tag` | `tag` |
| `BlogSlugEntityType` | `Post` | `post` |
<!-- /generated:enums -->

### Contracts

`BlogAuthorContract` represents the external author boundary with single (`resolveAuthor(string $authorId): ?BlogAuthorData`) and batch (`resolveAuthors(array $authorIds): array`) lookup methods; `BlogServiceProvider` registers `NullBlogAuthorResolver` via `bindIf`. `BlogMarkdownRenderer` defines `render(string $markdown): string` and `renderInline(string $markdown): string`, bound by default via `bindIf` to `CommonMarkBlogMarkdownRenderer`. `BlogActorResolver` exposes `resolveActorId(): ?string` for HTTP requests without importing host user models, bound by default via `bindIf` to `DefaultBlogActorResolver`. `BlogReactableContract` is implemented by `BlogPost` and `BlogComment`. `BlogAuthorizer` accepts `BlogAuthorizationContext` through `allows(BlogAuthorizationContext $context): bool` and defaults via `bindIf` to fail-closed `DenyAllBlogAuthorizer`.

<!-- generated:contracts -->
| Contract | Member |
| --- | --- |
| `BlogActorResolver` | `resolveActorId(): ?string` |
| `BlogAuthorContract` | `resolveAuthor(string $authorId): ?BlogAuthorData` |
| `BlogAuthorContract` | `resolveAuthors(array $authorIds): array` |
| `BlogAuthorizationContext` | `__construct(string $actorId, BlogAbility $ability, mixed $subject = null)` |
| `BlogAuthorizer` | `allows(BlogAuthorizationContext $context): bool` |
| `BlogMarkdownRenderer` | `render(string $markdown): string` |
| `BlogMarkdownRenderer` | `renderInline(string $markdown): string` |
| `BlogReactableContract` | `getId(): int` |
| `BlogReactableContract` | `getAuthorId(): string` |
| `BlogReactableContract` | `incrementLikes(): void` |
| `BlogReactableContract` | `decrementLikes(): void` |
| `BlogReactableContract` | `incrementDislikes(): void` |
| `BlogReactableContract` | `decrementDislikes(): void` |
| `BlogReactableContract` | `incrementBookmarks(): void` |
| `BlogReactableContract` | `decrementBookmarks(): void` |
<!-- /generated:contracts -->

### Services

`NullBlogAuthorResolver`, `CommonMarkBlogMarkdownRenderer`, `BlogAbilityCatalog`, `CustomBlogAbilityService`, `BlogContentCleanupService`, `BlogFeaturedImageResolver`, `BlogGuestAccessService`, `BlogImageAttachmentService`, `BlogModerationTransitionService`, `BlogParticipationGuard`, `BlogProfanityFilterService`, `BlogReactionReputationService`, `BlogReputationPolicyService`, `BlogSlugRedirectService`, `BlogPostShareCardBuilder`, `BlogPostSeoBuilder`, `BlogListingSeoBuilder`, and `BlogSeoService` provide author fallback resolution, sanitized Markdown rendering, custom-ability management and caching, polymorphic/image cleanup, featured-image resolution, guest-access policy, attachment sync, moderation transitions, suspension guards, profanity/link filtering, reputation accounting, slug redirects, and presentation-agnostic SEO/share-card orchestration backed by `studeo/seo` and `Studeo\Blog\Support\BlogSeoConfig`.

<!-- generated:services -->
| Service | Method |
| --- | --- |
| `BlogAbilityCatalog` | `keys(): array` |
| `BlogAbilityCatalog` | `has(string $key): bool` |
| `BlogAbilityCatalog` | `forget(): void` |
| `BlogContentCleanupService` | `snapshotForCategory(BlogCategory $category): array` |
| `BlogContentCleanupService` | `snapshotForPost(BlogPost $post): array` |
| `BlogContentCleanupService` | `purgeTargets(array $targets): void` |
| `BlogContentCleanupService` | `purgeComment(int $commentId): void` |
| `BlogFeaturedImageResolver` | `resolve(?BlogImage $image): array` |
| `BlogFeaturedImageResolver` | `resolveUrl(?BlogImage $image): ?string` |
| `BlogGuestAccessService` | `allowsGuestReading(): bool` |
| `BlogGuestAccessService` | `allowsGuestVoting(): bool` |
| `BlogGuestAccessService` | `allowsGuestPosting(): bool` |
| `BlogGuestAccessService` | `canRead(?string $actorId): bool` |
| `BlogGuestAccessService` | `canVote(?string $actorId): bool` |
| `BlogGuestAccessService` | `canBookmark(?string $actorId): bool` |
| `BlogGuestAccessService` | `canPost(?string $actorId): bool` |
| `BlogGuestAccessService` | `canComment(?string $actorId): bool` |
| `BlogGuestAccessService` | `canInteract(?string $actorId): bool` |
| `BlogImageAttachmentService` | `validateFeaturedImage(?int $featuredImageId, string $uploaderId, ?int $postId = null): void` |
| `BlogImageAttachmentService` | `syncForPost(int $postId, string $body, ?int $featuredImageId, string $uploaderId): void` |
| `BlogListingSeoBuilder` | `buildListing(string $path, array $query, string $defaultSort, string $sortParam, string $title, ?string $description, bool $isPublic, ?string $baseUrl, array $extraSchemas = [], bool $generateImage = true): SeoMetaData` |
| `BlogListingSeoBuilder` | `buildSearch(?string $title = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `BlogListingSeoBuilder` | `buildScreen(string $screenKey, array $parameters = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `BlogListingSeoBuilder` | `breadcrumbs(string $label, string $path, ?string $baseUrl, ?string $pathPrefix): ?array` |
| `BlogModerationTransitionService` | `adjustCountersForStatusChange(BlogPost\|BlogComment $content, BlogContentStatus $previousStatus, BlogContentStatus $newStatus): void` |
| `BlogModerationTransitionService` | `decrementCounterForTarget(string $type, int $id): void` |
| `BlogModerationTransitionService` | `claimFirstPublishReputationInput(BlogPost $post): ?BlogReputationPointInput` |
| `BlogModerationTransitionService` | `firstApprovalReputationInput(BlogPost\|BlogComment $content, BlogContentStatus $previousStatus, BlogContentStatus $newStatus, bool $wasNeverApproved): ?BlogReputationPointInput` |
| `BlogModerationTransitionService` | `commentApprovedReputationInput(BlogComment $comment): BlogReputationPointInput` |
| `BlogParticipationGuard` | `ensureNotSuspended(string $userId): void` |
| `BlogPostSeoBuilder` | `build(BlogPost $post, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `BlogPostShareCardBuilder` | `isPostPublic(BlogPost $post): bool` |
| `BlogPostShareCardBuilder` | `build(BlogPost $post, ?int $commentId = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true, ?array $resolvedAuthors = null): ShareCardData` |
| `BlogPostShareCardBuilder` | `toSeoAuthor(?BlogAuthorData $author): ?AuthorData` |
| `BlogProfanityFilterService` | `clearCache(): void` |
| `BlogProfanityFilterService` | `containsProfanity(string $text): bool` |
| `BlogProfanityFilterService` | `loadBannedKeywords(): array` |
| `BlogProfanityFilterService` | `exceedsLinkLimit(string $text): bool` |
| `BlogProfanityFilterService` | `countLinks(string $text): int` |
| `BlogReactionReputationService` | `transitionsFor(string $authorId, string $actorId, BlogReactionType $type, string $referenceType, int $referenceId, bool $reverting): array` |
| `BlogReputationPolicyService` | `resolveEffectivePoints(BlogReputationPointInput $data): int` |
| `BlogSeoService` | `forPost(BlogPost $post, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `BlogSeoService` | `forPostShareCard(BlogPost $post, ?int $commentId = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): ShareCardData` |
| `BlogSeoService` | `forIndex(array $query = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `BlogSeoService` | `forCategory(BlogCategory $category, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `BlogSeoService` | `forTag(BlogTag $tag, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `BlogSeoService` | `forLeaderboard(array $query = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `BlogSeoService` | `forSearch(?string $title = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `BlogSeoService` | `forScreen(string $screenKey, array $parameters = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `BlogSeoService` | `canonicalPostUrl(BlogPost\|string $postOrSlug, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null): string` |
| `BlogSeoService` | `postShareUrl(BlogPost\|string $postOrSlug, ?int $commentId = null, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null): string` |
| `BlogSeoService` | `canonicalUrlForRedirect(BlogSlugRedirectData $redirect, ?string $baseUrl = null, ?string $pathPrefix = null): string` |
| `BlogSeoService` | `serializeJsonLd(SeoMetaData $meta): ?string` |
| `BlogSlugRedirectService` | `recordSlugChange(BlogSlugEntityType $entityType, int $entityId, ?string $previousSlug, string $currentSlug): void` |
| `BlogSlugRedirectService` | `forgetForEntity(BlogSlugEntityType $entityType, int $entityId): void` |
| `BlogSlugRedirectService` | `forgetForEntities(BlogSlugEntityType $entityType, array $entityIds): void` |
| `CommonMarkBlogMarkdownRenderer` | `render(string $markdown): string` |
| `CommonMarkBlogMarkdownRenderer` | `renderInline(string $markdown): string` |
| `CustomBlogAbilityService` | `create(array $attributes): int` |
| `CustomBlogAbilityService` | `update(int $id, array $attributes): bool` |
| `CustomBlogAbilityService` | `validatedAttributes(array $attributes): array` |
| `NullBlogAuthorResolver` | `resolveAuthor(string $authorId): ?BlogAuthorData` |
| `NullBlogAuthorResolver` | `resolveAuthors(array $authorIds): array` |
<!-- /generated:services -->

### Commands

The package registers Artisan scaffolding commands when running in the console.

<!-- generated:commands -->
| Command | Description |
| --- | --- |
| `blog:abilities {--force : Replace the generated files if they already exist}` | Scaffold custom blog ability storage for the consuming application |
| `blog:install {--force : Overwrite existing published configuration and migration files} {--frontend= : Frontend package guidance to display: none, livewire or inertia} {--abilities : Also scaffold optional custom blog abilities via blog:abilities}` | Install Studeo Blog configuration, migrations, and optional frontend setup guidance |
<!-- /generated:commands -->

### Events

Domain events under `Studeo\Blog\Events\` are `final readonly` classes carrying scalar and enum payloads (never Eloquent models) and are dispatched only after the enclosing database transaction commits (`DB::afterCommit()`).

- `Studeo\Blog\Events\BlogCategorySaved` (`int $categoryId, string $slug, string $actorId, bool $isCreated`)
- `Studeo\Blog\Events\BlogCategoryDeleted` (`int $categoryId, string $slug, string $actorId`)
- `Studeo\Blog\Events\BlogCategoryPinned` (`int $categoryId, string $actorId, bool $isPinned`)
- `Studeo\Blog\Events\BlogCategoryEnabledToggled` (`int $categoryId, string $actorId, bool $isEnabled`)
- `Studeo\Blog\Events\BlogTagSaved` (`int $tagId, string $slug, string $actorId, bool $isCreated`)
- `Studeo\Blog\Events\BlogTagDeleted` (`int $tagId, string $slug, string $actorId`)
- `Studeo\Blog\Events\BlogPostCreated` (`int $postId, int $categoryId, string $authorId, BlogContentStatus $status, ?string $publishedAt`)
- `Studeo\Blog\Events\BlogPostUpdated` (`int $postId, int $categoryId, string $actorId, BlogContentStatus $status`)
- `Studeo\Blog\Events\BlogPostDeleted` (`int $postId, int $categoryId, string $authorId, string $actorId`)
- `Studeo\Blog\Events\BlogPostPublished` (`int $postId, string $actorId, string $publishedAt`)
- `Studeo\Blog\Events\BlogPostUnpublished` (`int $postId, string $actorId`)
- `Studeo\Blog\Events\BlogPostPinned` (`int $postId, string $actorId, bool $isPinned`)
- `Studeo\Blog\Events\BlogPostLocked` (`int $postId, string $actorId, bool $isLocked`)
- `Studeo\Blog\Events\BlogPostEnabledToggled` (`int $postId, string $actorId, bool $isEnabled`)
- `Studeo\Blog\Events\BlogCommentCreated` (`int $commentId, int $postId, string $authorId, BlogContentStatus $status`)
- `Studeo\Blog\Events\BlogCommentUpdated` (`int $commentId, int $postId, string $actorId, BlogContentStatus $status`)
- `Studeo\Blog\Events\BlogCommentDeleted` (`int $commentId, int $postId, string $authorId, string $actorId`)
- `Studeo\Blog\Events\BlogReactionToggled` (`string $userId, string $reactableType, int $reactableId, BlogReactionType $type, string $scope, string $action`)
- `Studeo\Blog\Events\BlogContentFlagged` (`int $flagId, string $userId, string $flaggableType, int $flaggableId, BlogFlagReason $reason, bool $quarantined`)
- `Studeo\Blog\Events\BlogContentModerated` (`string $contentType, int $contentId, int $postId, string $actorId, BlogContentStatus $previousStatus, BlogContentStatus $status`)
- `Studeo\Blog\Events\BlogUserSuspended` (`int $suspensionId, string $userId, string $actorId, string $reason, ?string $suspendedUntil`)
- `Studeo\Blog\Events\BlogUserUnsuspended` (`string $userId, string $actorId`)
- `Studeo\Blog\Events\BlogReputationAwarded` (`int $ledgerId, string $userId, ?string $actorId, int $points, string $action, ?string $referenceType, ?int $referenceId`)
- `Studeo\Blog\Events\BlogImageUploaded` (`int $imageId, string $userId, string $directory, string $preset, int $width, int $height`)

### Exceptions

Domain rule violations throw `final` subclasses extending `abstract class Studeo\Blog\Exceptions\BlogException extends DomainException` (including `BlogContentNotFoundException::category()`, `BlogContentNotFoundException::comment()`, `BlogImageException::uploadsDisabled()`, `PostLockedException::forComments()`, and `UnsupportedTargetTypeException::moderatable()`), while `BlogAuthorizer` denials continue throwing `Illuminate\Auth\Access\AuthorizationException`:

<!-- generated:exceptions -->
| Exception | Extends |
| --- | --- |
| `BlogContentNotFoundException` | `BlogException` |
| `BlogException` | `DomainException` |
| `BlogImageException` | `BlogException` |
| `DuplicateFlagException` | `BlogException` |
| `PostLockedException` | `BlogException` |
| `SelfReactionNotAllowedException` | `BlogException` |
| `UnsupportedTargetTypeException` | `BlogException` |
| `UserSuspendedException` | `BlogException` |
<!-- /generated:exceptions -->

### Validation rules

Public format-only validation rule classes under `Studeo\Blog\Rules\` expose static `rules(): array` without database `exists` or `unique` checks:

<!-- generated:rules -->
| Rule class | Call |
| --- | --- |
| `CategoryRules` | `rules(): array` |
| `CommentRules` | `rules(): array` |
| `CustomAbilityRules` | `rules(): array` |
| `FlagRules` | `rules(): array` |
| `ImageRules` | `rules(): array` |
| `PostRules` | `rules(): array` |
| `ReactionRules` | `rules(): array` |
| `ReputationPointRules` | `rules(): array` |
| `SuspensionRules` | `rules(): array` |
| `TagRules` | `rules(): array` |
<!-- /generated:rules -->

### Screens

`Studeo\Blog\Screens` exposes `all()`, `prefix(?string $override = null)`, `name(string $key)`, `path(string $key, ?string $prefix = null)`, `pathFor(string $key, array $parameters = [], ?string $prefix = null)`, `requires(string $key)`, `then(string $key, string $verb)`, `allowsGuest(string $key)`, and `requiresAuth(string $key)` for canonical screen metadata shared across optional frontend integrations. `Studeo\Blog\Blog` exposes `ignoreRoutes()`, `routesAreIgnored()`, `shouldRegisterRoutes(bool $configEnabled)`, and `flushState()`.

### SEO and share cards

`BlogSeoService` and its collaborators (`BlogPostSeoBuilder`, `BlogPostShareCardBuilder`, `BlogListingSeoBuilder`, `Support\BlogSeoConfig`) integrate with `studeo/seo` (`Studeo\Seo\Data\SeoMetaData`, `Studeo\Seo\Data\ShareCardData`, `Studeo\Seo\Data\ShareCardImageData`, `Studeo\Seo\Enums\RobotsDirective`, `Studeo\Seo\Services\OgImageGenerator`, and `Studeo\Seo\Contracts\OgImageDriver`) to provide headless post, listing, leaderboard, search, screen, deep-link share-card, and `BlogPosting`/`BreadcrumbList` JSON-LD outputs with fail-closed privacy.

### HTTP API

When `blog.routes.enabled` is `true` and `Blog::ignoreRoutes()` has not been called, `BlogServiceProvider` loads the opt-in JSON endpoints under `blog.routes.prefix` (`api/blog` by default). `Studeo\Blog\Http\DefaultBlogActorResolver` implements `BlogActorResolver`, `Studeo\Blog\Http\ActorContext` resolves the active request actor, `SavePostRequest` excludes `author_id`, `is_pinned`, and `is_locked`, `DiscoveryController::posts()` scopes `/me/posts` strictly to the resolved actor, `ModerationController::queue()` limits results to the actor's granted `PostModerate`/`CommentModerate` types, `ModerationController::suspensions()` requires `BlogAbility::UserSuspend`, `ImageController::store()` delegates multipart uploads to `UploadBlogImageAction`, post/comment write and state controllers hydrate rendered `body_html` and featured image URLs in responses, `BlogExceptionResponder` maps `BlogException` subclasses to HTTP error JSON responses, and `Studeo\Blog\Http\Middleware\EnsureBlogJsonResponse`, `EnsureBlogGuestReadAllowed`, and `EnsureBlogActorAuthenticated` enforce JSON negotiation and guest read-only / authenticated write boundaries. `Studeo\Blog\Screens` validates prefixes and route parameters (`Screens::prefix()`, `Screens::pathFor()`) against schemes, dot-segment traversal, query/fragment injection, backslashes, and control characters.

### Frontend catalogue

`Studeo\Blog\Support\FrontendCatalogue` (`all()`, `find(string $key)`, `keys()`), `Studeo\Blog\Support\Frontend`, and `Studeo\Blog\Support\InstalledPackages` (`has(string $package)`) back `blog:install` guidance for `studeo/blog-livewire` (`livewire`) and `studeo/blog-inertia-vue` (`inertia`) without adding frontend package dependencies to core.

### Authorization

Blog publishes canonical abilities as package-owned API, not as mutable application configuration. Consumers map those identifiers to their own roles and assignments. `BlogAuthorizationContext` carries the scalar actor ID, ability, and optional subject to the host-supplied `BlogAuthorizer`. Mutating actions check their corresponding `BlogAbility` cases before persistence and throw `AuthorizationException` on denial. Actorless actions (`AwardBlogReputationPointsAction`, `PruneOrphanedBlogImagesAction`, `RecordBlogPostViewAction`) carry the `Studeo\Blog\Support\PublicAction` attribute.

`CustomBlogAbilityService`, `CustomBlogAbility`, and `BlogAbilityCatalog` are the extension seam for consuming applications. `CustomBlogAbilityService` exposes `create(array $attributes): int`, `update(int $id, array $attributes): bool`, and `validatedAttributes(array $attributes): array`; it validates the `app.blog.*` namespace, enforces unique keys on creation and immutable keys on update, persists only approved metadata, and invalidates the catalog after writes. Custom abilities are stored in the consumer-owned `blog_custom_abilities` table. `BlogAbilityCatalog` exposes `keys(): array`, `has(string $key): bool`, and `forget(): void`, falling back to core enum keys when the optional table is absent and failing closed for disabled or unknown keys; it never stores role mappings or actor-specific decisions.

### Identity and content integration

Blog author and actor identifiers are opaque scalar values supplied by the host application and support UUID or ULID contracts. Blog does not import a host user model or require a host user foreign key; host applications may bind `BlogAuthorContract` to hydrate typed non-PII `BlogAuthorData` metadata (`id`, `name`, `username`, `avatar_url`). A Blog post may later integrate with an optional `studeo/content` document alongside Markdown authoring; this is not required by the core API.

## Laravel integration

`BlogServiceProvider` merges package configuration, registers `bindIf` defaults for `BlogAuthorizer` (`DenyAllBlogAuthorizer`), `BlogAuthorContract` (`NullBlogAuthorResolver`), `BlogMarkdownRenderer` (`CommonMarkBlogMarkdownRenderer`), and `BlogActorResolver` (`DefaultBlogActorResolver`), loads package migrations, registers opt-in JSON API routes only when `blog.routes.enabled` is `true` and `Blog::ignoreRoutes()` has not been called, registers the `blog:abilities` and `blog:install` commands, and exposes `blog-config` and `blog-migrations` publish tags when running in the console. The core package registers zero routes by default and zero views. Optional integrations are separate packages named `studeo/blog-livewire` and `studeo/blog-inertia-vue`, each owning its own `<package>:install` command.

## Configuration

The blog configuration contains `table_prefix`, `tables`, `reputation`, `moderation`, `guest_access`, `search`, `routes`, `screens`, `seo`, and `images` sections. `Studeo\Blog\Support\Tables` resolves configured table names (`Tables::name()`) and deterministic bounded index, unique, foreign-key, and check-constraint names (`Tables::indexName()`), allowing consuming applications to customize the shared prefix or per-table suffixes across PostgreSQL and MySQL. Configuration may provide feature settings, but it is not the source of truth for canonical authorization identifiers. The optional `blog:abilities` command publishes the custom-ability migration and model using the configured custom abilities table name.

## Stability

The exact method signatures, constructor inputs, validation rules, return types, and exceptions must match the implementation and be covered by focused tests before a release contract is declared complete.
