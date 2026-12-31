<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Models\ForumTopic;
use App\Models\ForumTopicComment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Point forum_topics.latest_comment_id and forums.latest_comment_id at the
 * newest authorized, non-deleted post.
 */
class RecalculateForumLatestCommentsAction
{
    /**
     * @param iterable<int|null> $forumTopicIds may contain nulls and/or duplicates
     */
    public function execute(iterable $forumTopicIds): void
    {
        $topicIds = collect($forumTopicIds)->filter()->unique()->values()->all();
        if (empty($topicIds)) {
            return;
        }

        $topics = ForumTopic::withTrashed()
            ->whereIn('id', $topicIds)
            ->get(['id', 'forum_id']);

        foreach ($topics as $topic) {
            DB::table('forum_topics') // skip model events and timestamps
                ->where('id', $topic->id)
                ->update(['latest_comment_id' => $this->findLatestCommentId(
                    ForumTopicComment::query()->where('forum_topic_id', $topic->id)
                )]);
        }

        foreach ($topics->pluck('forum_id')->filter()->unique() as $forumId) {
            DB::table('forums') // skip model events and timestamps
                ->where('id', $forumId)
                ->update(['latest_comment_id' => $this->findLatestCommentId(
                    ForumTopicComment::query()->whereHas('forumTopic', fn ($query) => $query->where('forum_id', $forumId))
                )]);
        }
    }

    /**
     * @param Builder<ForumTopicComment> $query
     */
    private function findLatestCommentId(Builder $query): ?int
    {
        return $query->authorized()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('id');
    }
}
