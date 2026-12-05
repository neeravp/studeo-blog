# Security

Please report suspected vulnerabilities privately to the package maintainer. Do not disclose credentials, private user data, or an exploitable proof of concept in a public issue.

Blog does not authenticate users or select an authorization guard. Consuming applications must authenticate callers and provide authorization through the documented contract.

## Trust boundaries and authorization

- **Fail-closed host contracts**: `BlogServiceProvider` binds `DenyAllBlogAuthorizer` for `BlogAuthorizer` by default so all privileged actions deny until a host authorizer is registered. HTTP actor resolution delegates to `BlogActorResolver` (`DefaultBlogActorResolver`), reading only a scalar identifier without importing a host user model.
- **Unconditional guest write protection**: `BlogGuestAccessService` gates public reads behind `blog.guest_access.allow_reading` while unconditionally forbidding guest posting, commenting, voting, bookmarking, flagging, moderation, and actor-scoped endpoints regardless of `guest_access.allow_voting` or `guest_access.allow_posting`.
- **Action-level ability enforcement**: `CreateBlogPostAction` checks `BlogAbility::PostPublish`, `BlogAbility::PostPin`, and `BlogAbility::PostLock` alongside `PostCreate` whenever published, pinned, or locked state is requested. `UpdateBlogPostAction` enforces `PostUpdate`, validates target category existence, and preserves `author_id`, `published_at`, `is_pinned`, and `is_locked` (while `SavePostRequest` strips `author_id`, `is_pinned`, and `is_locked` from mass-assignment inputs).
- **Actor-scoped draft and moderation isolation**: `DiscoveryController::posts()` scopes `/me/posts` strictly to the resolved actor ID, ignoring spoofed query overrides. `ModerationController::queue()` restricts results to the subset of `post` and `comment` types for which the actor is granted `PostModerate` or `CommentModerate`, failing with `AuthorizationException` if none are permitted, and `ModerationController::suspensions()` requires `BlogAbility::UserSuspend`.
- **Active suspension enforcement**: `BlogParticipationGuard` blocks suspended actors across post and comment creation/editing, post publishing, image uploads, reaction toggles, and content flagging.
- **Image upload validation and ownership**: `UploadBlogImageAction` enforces `BlogParticipationGuard`, requires at least one authoring ability (`PostCreate` or `PostUpdate`), delegates magic-byte/type/pixel validation and EXIF-stripping WebP re-encoding to `studeo/images`, binds attachments only to images uploaded by the saving author (`BlogImageAttachmentService`), and deletes disk directories only after transaction commit.

## Input validation, path safety, and search

- **Slug validation and normalization**: `CategoryRules`, `TagRules`, and `PostRules` validate explicit slugs against lowercase ASCII alphanumeric segments separated by single hyphens. Domain actions normalize generated slugs and emit deterministic lowercase `category-`, `post-`, and `tag-` fallbacks for blank or symbol-only inputs.
- **Canonical screen path validation**: `Screens::prefix()` and `Screens::pathFor()` reject URI schemes (`http:`, `javascript:`, protocol-relative prefixes), dot-segment traversal (`.`, `..`), query or fragment markers, backslashes, and control characters before building paths.
- **Search wildcard escaping**: `SearchBlogPostsQuery` skips empty or whitespace-only queries and escapes SQL `LIKE` wildcards (`!`, `%`, `_`) using `ESCAPE '!'`.

## Markdown rendering, PII, and SEO privacy

- **Sanitized Markdown**: `CommonMarkBlogMarkdownRenderer` configures `html_input => 'escape'`, `allow_unsafe_links => false`, bounded `max_nesting_level`, keeps raw HTML escaped even inside `++underlined++` spans, and adds `rel="nofollow ugc noopener noreferrer"` to external links.
- **Non-PII author projection**: `BlogAuthorContract` exposes only `BlogAuthorData` (`id`, `name`, `username`, `avatar_url`) and never requests or serializes email addresses or credentials.
- **Fail-closed SEO metadata**: `BlogSeoService` emits `noindex, nofollow`, omits JSON-LD, scrubs metadata, and skips author or image generation whenever reading is restricted or a category, post, or deep-linked comment target is disabled, draft, scheduled, or non-active, and encodes JSON-LD through `studeo/seo` (`serializeJsonLd()`) to protect inline `<script>` tags.

## Data and concurrency integrity

- **Row-level locking and idempotency**: Transactional `lockForUpdate()` guards protect reaction toggling and flag quarantine thresholds, alongside database uniqueness constraints, atomic `first_published_awarded` claim guards, and zero-floor counter decrement guards preventing unsigned counter underflow.
- **Moderation state and cleanup**: Quarantine preserves existing `pending_moderation` and `spam` statuses rather than downgrading them to `flagged`, `BlogContentCleanupService` purges polymorphic `BlogReaction` and `BlogFlag` records and attached images on category, post, and comment deletion, `DeleteBlogPostAction` and `DeleteBlogCommentAction` reverse only the recorded publication/approval ledger awards, and `BlogReputationPolicyService` deduplicates one-shot reversals against the latest ledger entry.
