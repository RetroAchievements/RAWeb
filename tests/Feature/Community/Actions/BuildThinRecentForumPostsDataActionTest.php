<?php

declare(strict_types=1);

use App\Community\Actions\BuildThinRecentForumPostsDataAction;
use App\Community\Actions\GetLatestCommentPerRecentForumTopicAction;
use App\Enums\Permissions;
use App\Models\ForumTopic;
use App\Models\ForumTopicComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function thinTopic(array $attributes = []): ForumTopic
{
    return ForumTopic::factory()->create(array_merge([
        'required_permissions' => 0,
        'author_id' => User::factory()->create()->id,
    ], $attributes));
}

function thinPost(ForumTopic $topic, User $author, string $body, string $createdAt): ForumTopicComment
{
    return ForumTopicComment::factory()->create([
        'forum_topic_id' => $topic->id,
        'author_id' => $author->id,
        'body' => $body,
        'is_authorized' => true,
        'created_at' => $createdAt,
    ]);
}

it('given several posts in one topic, the topic appears once with its latest post', function () {
    // ARRANGE
    $author = User::factory()->create();
    $busyTopic = thinTopic();
    $quietTopic = thinTopic();

    thinPost($quietTopic, $author, 'quiet post', '2026-08-01 09:00:00');
    thinPost($busyTopic, $author, 'older post', '2026-08-01 10:00:00');
    thinPost($busyTopic, $author, 'newer post', '2026-08-02 10:00:00');

    // ACT
    $result = (new BuildThinRecentForumPostsDataAction())->execute(permissions: Permissions::Registered);

    // ASSERT
    expect($result)->toHaveCount(2);
    expect($result->pluck('id')->all())->toEqual([$busyTopic->id, $quietTopic->id]);
    expect($result->first()->latestComment->body)->toEqual('newer post');
});

it('given one topic holds more recent posts than a single scan chunk, older topics still fill the remaining rows', function () {
    // ARRANGE
    $author = User::factory()->create();
    $olderTopicA = thinTopic();
    $olderTopicB = thinTopic();
    $busyTopic = thinTopic();

    thinPost($olderTopicA, $author, 'older topic a', '2026-08-01 08:00:00');
    thinPost($olderTopicB, $author, 'older topic b', '2026-08-01 09:00:00');
    ForumTopicComment::factory()->count(GetLatestCommentPerRecentForumTopicAction::SCAN_CHUNK_SIZE + 50)->sequence(
        fn ($sequence) => ['created_at' => Carbon::parse('2026-08-02 10:00:00')->addMinutes($sequence->index)],
    )->create([
        'forum_topic_id' => $busyTopic->id,
        'author_id' => $author->id,
        'is_authorized' => true,
    ]);

    // ACT
    $result = (new BuildThinRecentForumPostsDataAction())->execute(permissions: Permissions::Registered);

    // ASSERT
    expect($result->pluck('id')->all())->toEqual([$busyTopic->id, $olderTopicB->id, $olderTopicA->id]);
});

it('given a topic the viewer lacks permission to see, its posts are not returned', function () {
    // ARRANGE
    $author = User::factory()->create();
    $staffTopic = thinTopic(['required_permissions' => Permissions::Moderator]);
    $publicTopic = thinTopic();

    thinPost($publicTopic, $author, 'public post', '2026-08-01 10:00:00');
    thinPost($staffTopic, $author, 'staff post', '2026-08-02 10:00:00');

    // ACT
    $result = (new BuildThinRecentForumPostsDataAction())->execute(permissions: Permissions::Registered);

    // ASSERT
    expect($result)->toHaveCount(1);
    expect($result->first()->latestComment->body)->toEqual('public post');
});

it('given the newest post is by a masked author, the next visible post leads', function () {
    // ARRANGE
    $masked = User::factory()->create();
    $visible = User::factory()->create();
    $topic = thinTopic();

    thinPost($topic, $visible, 'visible post', '2026-08-01 10:00:00');
    thinPost($topic, $masked, 'masked post', '2026-08-02 10:00:00');

    // ACT
    $result = (new BuildThinRecentForumPostsDataAction())->execute(
        permissions: Permissions::Registered,
        maskedAuthorIds: [$masked->id],
    );

    // ASSERT
    expect($result)->toHaveCount(1);
    expect($result->first()->latestComment->body)->toEqual('visible post');
});

it('given a masked author, none of their posts are returned', function () {
    // ARRANGE
    $masked = User::factory()->create();
    $visible = User::factory()->create();
    $topic = thinTopic();

    thinPost($topic, $masked, 'masked one', '2026-08-01 10:00:00');
    thinPost($topic, $masked, 'masked two', '2026-08-02 10:00:00');
    thinPost($topic, $visible, 'visible one', '2026-08-03 10:00:00');

    // ACT
    $result = (new BuildThinRecentForumPostsDataAction())->execute(
        permissions: Permissions::Registered,
        maskedAuthorIds: [$masked->id],
    );

    // ASSERT
    expect($result)->toHaveCount(1);
    expect($result->first()->latestComment->body)->toEqual('visible one');
});

it('given a topic started by a masked author, none of its posts appear even from other authors', function () {
    // ARRANGE
    $masked = User::factory()->create();
    $visible = User::factory()->create();

    $maskedTopic = ForumTopic::factory()->create([
        'required_permissions' => 0,
        'author_id' => $masked->id,
    ]);
    $visibleTopic = ForumTopic::factory()->create([
        'required_permissions' => 0,
        'author_id' => $visible->id,
    ]);

    thinPost($maskedTopic, $visible, 'a reply inside a blocked topic', '2026-08-02 10:00:00');
    thinPost($visibleTopic, $visible, 'an ordinary post', '2026-08-01 10:00:00');

    // ACT
    $result = (new BuildThinRecentForumPostsDataAction())->execute(
        permissions: Permissions::Registered,
        maskedAuthorIds: [$masked->id],
    );

    // ASSERT
    expect($result)->toHaveCount(1);
    expect($result->first()->latestComment->body)->toEqual('an ordinary post');
});
