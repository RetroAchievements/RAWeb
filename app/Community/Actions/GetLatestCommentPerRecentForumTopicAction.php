<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Enums\Permissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Find the most recently active forum topics the viewer can see.
 * Each topic appears once with its latest visible comment to keep one busy
 * topic from filling every row in the site UI.
 */
class GetLatestCommentPerRecentForumTopicAction
{
    public const int SCAN_CHUNK_SIZE = 100;
    private const int MAX_SCANNED_COMMENTS = 2000;

    /**
     * @param array<int, int> $maskedAuthorIds authors the viewer has blocked
     * @return Collection<int, array> comment rows, newest first
     */
    public function execute(
        int $limit,
        int $permissions = Permissions::Unregistered,
        array $maskedAuthorIds = [],
    ): Collection {
        $commentIds = $this->findLatestVisibleCommentIdPerTopic($limit, $permissions, $maskedAuthorIds);
        if (empty($commentIds)) {
            return collect();
        }

        return DB::table('forum_topic_comments as ftc')
            ->join('forum_topics as ft', 'ft.id', '=', 'ftc.forum_topic_id')
            ->leftJoin('users as ua', 'ua.id', '=', 'ftc.author_id')
            ->select([
                'ftc.created_at as PostedAt',
                'ftc.body as Payload',
                'ua.username as Author',
                'ua.display_name as AuthorDisplayName',
                'ua.avatar_updated_at',
                'ft.id as ForumTopicID',
                'ft.title as ForumTopicTitle',
                'ftc.author_id as author_id',
                'ftc.id as CommentID',
            ])
            ->whereIn('ftc.id', $commentIds)
            ->orderByDesc('ftc.id')
            ->get()
            ->map(fn (object $row): array => (array) $row);
    }

    /**
     * Scan recent comments in descending ID chunks and check their topics separately.
     * Joining forum_topics while sorting all comments is slow.
     *
     * @param array<int, int> $maskedAuthorIds
     * @return array<int, int> comment IDs, newest first
     */
    private function findLatestVisibleCommentIdPerTopic(int $limit, int $permissions, array $maskedAuthorIds): array
    {
        $seenTopicIds = [];
        $visibleCommentIds = [];

        $commentChunks = DB::table('forum_topic_comments')
            ->select(['id', 'forum_topic_id'])
            ->where('is_authorized', 1)
            ->whereNull('deleted_at')
            ->whereNotIn('author_id', $maskedAuthorIds)
            ->lazyByIdDesc(self::SCAN_CHUNK_SIZE)
            ->take(self::MAX_SCANNED_COMMENTS)
            ->chunk(self::SCAN_CHUNK_SIZE);

        foreach ($commentChunks as $comments) {
            // Comments arrive newest first. Keep only the first comment seen per topic.
            $candidateCommentIdByTopic = [];
            foreach ($comments as $comment) {
                if (!isset($seenTopicIds[$comment->forum_topic_id])) {
                    $seenTopicIds[$comment->forum_topic_id] = true;
                    $candidateCommentIdByTopic[$comment->forum_topic_id] = $comment->id;
                }
            }

            if (!empty($candidateCommentIdByTopic)) {
                $visibleTopicIds = DB::table('forum_topics')
                    ->whereIn('id', array_keys($candidateCommentIdByTopic))
                    ->where('required_permissions', '<=', $permissions)
                    ->whereNull('deleted_at')
                    ->whereNotIn('author_id', $maskedAuthorIds)
                    ->pluck('id')
                    ->flip();

                foreach ($candidateCommentIdByTopic as $topicId => $commentId) {
                    if (!$visibleTopicIds->has($topicId)) {
                        continue;
                    }

                    $visibleCommentIds[] = $commentId;
                    if (count($visibleCommentIds) === $limit) {
                        return $visibleCommentIds;
                    }
                }
            }
        }

        return $visibleCommentIds;
    }
}
