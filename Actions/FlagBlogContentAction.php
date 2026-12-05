<?php

declare(strict_types=1);

namespace Studeo\Blog\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Studeo\Blog\Contracts\BlogAuthorizationContext;
use Studeo\Blog\Contracts\BlogAuthorizer;
use Studeo\Blog\Data\BlogFlagInput;
use Studeo\Blog\Enums\BlogAbility;
use Studeo\Blog\Enums\BlogContentStatus;
use Studeo\Blog\Events\BlogContentFlagged;
use Studeo\Blog\Exceptions\BlogContentNotFoundException;
use Studeo\Blog\Exceptions\DuplicateFlagException;
use Studeo\Blog\Exceptions\UnsupportedTargetTypeException;
use Studeo\Blog\Models\BlogComment;
use Studeo\Blog\Models\BlogFlag;
use Studeo\Blog\Models\BlogPost;
use Studeo\Blog\Services\BlogModerationTransitionService;
use Studeo\Blog\Services\BlogParticipationGuard;

final class FlagBlogContentAction
{
    public function __construct(
        private readonly BlogAuthorizer $authorizer,
        private readonly BlogModerationTransitionService $transitions,
        private readonly Dispatcher $events,
        private readonly BlogParticipationGuard $participation,
    ) {}

    /**
     * Submit a user report/flag against a blog post or comment and evaluate auto-quarantine.
     */
    public function __invoke(BlogFlagInput $data): BlogFlag
    {
        $this->authorize($data);

        return DB::transaction(function () use ($data): BlogFlag {
            $this->participation->ensureNotSuspended($data->user_id);
            $this->guardTargetExists($data->flaggable_type, $data->flaggable_id);
            $this->guardNoDuplicateUnresolvedFlag($data);

            $flag = $this->createFlagRecord($data);
            $quarantined = $this->evaluateAndQuarantineIfThresholdMet($data->flaggable_type, $data->flaggable_id);
            $this->dispatchFlaggedEvent($flag, $quarantined);

            return $flag;
        });
    }

    private function authorize(BlogFlagInput $data): void
    {
        $context = new BlogAuthorizationContext(
            actorId: $data->user_id,
            ability: $this->resolveFlagAbility($data->flaggable_type),
            subject: $data->flaggable_id,
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to flag blog content.');
        }
    }

    private function resolveFlagAbility(string $type): BlogAbility
    {
        return match ($type) {
            'post' => BlogAbility::PostFlag,
            'comment' => BlogAbility::CommentFlag,
            default => throw UnsupportedTargetTypeException::flaggable($type),
        };
    }

    private function guardTargetExists(string $type, int $id): void
    {
        $exists = match ($type) {
            'post' => BlogPost::query()->whereKey($id)->lockForUpdate()->exists(),
            'comment' => BlogComment::query()->whereKey($id)->lockForUpdate()->exists(),
            default => false,
        };

        if (! $exists) {
            throw BlogContentNotFoundException::flaggable($type, $id);
        }
    }

    private function guardNoDuplicateUnresolvedFlag(BlogFlagInput $data): void
    {
        $alreadyFlagged = BlogFlag::query()
            ->where('user_id', $data->user_id)
            ->where('flaggable_type', $data->flaggable_type)
            ->where('flaggable_id', $data->flaggable_id)
            ->unresolved()
            ->exists();

        if ($alreadyFlagged) {
            throw DuplicateFlagException::alreadyFlagged();
        }
    }

    private function createFlagRecord(BlogFlagInput $data): BlogFlag
    {
        return BlogFlag::create([
            'user_id' => $data->user_id,
            'flaggable_type' => $data->flaggable_type,
            'flaggable_id' => $data->flaggable_id,
            'reason' => $data->reason,
            'notes' => $data->notes,
        ]);
    }

    private function evaluateAndQuarantineIfThresholdMet(string $type, int $id): bool
    {
        $threshold = (int) config('blog.moderation.flag_threshold_for_quarantine', 3);
        $activeFlagsCount = $this->countUnresolvedFlags($type, $id);

        if ($activeFlagsCount < $threshold) {
            return false;
        }

        return $this->quarantineTarget($type, $id);
    }

    private function countUnresolvedFlags(string $type, int $id): int
    {
        return BlogFlag::query()
            ->where('flaggable_type', $type)
            ->where('flaggable_id', $id)
            ->unresolved()
            ->count();
    }

    private function quarantineTarget(string $type, int $id): bool
    {
        $query = $this->targetQuery($type);

        if ($query === null) {
            return false;
        }

        $activeQuarantined = $query
            ->where('id', $id)
            ->where('status', BlogContentStatus::Active->value)
            ->update(['status' => BlogContentStatus::Flagged->value]);

        if ($activeQuarantined > 0) {
            $this->transitions->decrementCounterForTarget($type, $id);

            return true;
        }

        return false;
    }

    /**
     * @return Builder<BlogPost>|Builder<BlogComment>|null
     */
    private function targetQuery(string $type): ?Builder
    {
        return match ($type) {
            'post' => BlogPost::query(),
            'comment' => BlogComment::query(),
            default => null,
        };
    }

    private function dispatchFlaggedEvent(BlogFlag $flag, bool $quarantined): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new BlogContentFlagged(
            flagId: $flag->id,
            userId: $flag->user_id,
            flaggableType: $flag->flaggable_type,
            flaggableId: $flag->flaggable_id,
            reason: $flag->reason,
            quarantined: $quarantined,
        )));
    }
}
