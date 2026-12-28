<?php

declare(strict_types=1);

namespace App\Community\Actions;

use App\Data\ForumTopicData;
use App\Enums\Permissions;
use App\Support\Shortcode\Shortcode;
use Illuminate\Support\Collection;

class BuildThinRecentForumPostsDataAction
{
    /**
     * @param array<int, int> $maskedAuthorIds authors the viewer has blocked
     * @return Collection<int, ForumTopicData>
     */
    public function execute(
        int $limit = 4,
        int $numMessageChars = 260,
        int $permissions = Permissions::Unregistered,
        array $maskedAuthorIds = [],
    ): Collection {
        $latestComments = (new GetLatestCommentPerRecentForumTopicAction())->execute($limit, $permissions, $maskedAuthorIds);

        $shortcodeRecords = Shortcode::fetchRecordsFor($latestComments->pluck('Payload'));

        return $latestComments->map(
            fn (array $post) => ForumTopicData::fromHomePageQuery($post, $numMessageChars, $shortcodeRecords)->include('latestComment')
        );
    }
}
