<?php

declare(strict_types=1);

use App\Community\Actions\UpdateGameClaimAction;
use App\Community\Enums\AwardType;
use App\Community\Enums\ClaimSetType;
use App\Community\Enums\ClaimStatus;
use App\Community\Enums\ClaimType;
use App\Community\Enums\SubscriptionSubjectType;
use App\Models\Achievement;
use App\Models\AchievementSetClaim;
use App\Models\Game;
use App\Models\PlayerBadge;
use App\Models\System;
use App\Models\User;
use App\Models\UserDelayedSubscription;
use App\Models\UserGameListEntry;
use App\Notifications\Achievement\SetAchievementsPublishedNotification;
use App\Notifications\Achievement\SetRevisionNotification;
use App\Platform\Actions\CheckForAchievementSetChangesAction;
use App\Platform\Actions\UpsertGameCoreAchievementSetFromLegacyFlagsAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function releaseNoticeCountForClaimTest(User $user, Game $game): int
{
    return UserDelayedSubscription::query()
        ->where('user_id', $user->id)
        ->where('subject_type', SubscriptionSubjectType::AchievementSetRelease)
        ->where('subject_id', $game->id)
        ->count();
}

it('given completion of a primary claim, then it also completes the collaboration claims', function () {
    // Arrange
    Notification::fake();
    Http::fake();

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);

    $waiter = User::factory()->create();
    UserGameListEntry::factory()->play()->create(['user_id' => $waiter->id, 'game_id' => $game->id]);

    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::NewSet,
        'status' => ClaimStatus::Active,
    ]);
    $collabClaim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'claim_type' => ClaimType::Collaboration,
        'set_type' => ClaimSetType::NewSet,
        'status' => ClaimStatus::Active,
    ]);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    $claim->refresh();
    $this->assertEquals($claim->status, ClaimStatus::Complete);
    $collabClaim->refresh();
    $this->assertEquals($collabClaim->status, ClaimStatus::Complete);
    expect(releaseNoticeCountForClaimTest($waiter, $game))->toEqual(1); // only one notice should be queued
});

it('given a set request and a new set claim, then it sends a release notification', function () {
    // Arrange
    Notification::fake();
    Http::fake();

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);

    $requester = User::factory()->create();
    UserGameListEntry::factory()->setRequest()->create(['user_id' => $requester->id, 'game_id' => $game->id]);

    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::NewSet,
        'status' => ClaimStatus::Active,
    ]);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    Notification::assertSentTo($requester, SetAchievementsPublishedNotification::class);
});

it('given a set request and a new set claim, then it does not send a release notification to a banned user', function () {
    // Arrange
    Notification::fake();
    Http::fake();

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);

    $requester = User::factory()->create(['banned_at' => Carbon::now()]);
    UserGameListEntry::factory()->setRequest()->create(['user_id' => $requester->id, 'game_id' => $game->id]);

    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::NewSet,
        'status' => ClaimStatus::Active,
    ]);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    Notification::assertNotSentTo($requester, SetAchievementsPublishedNotification::class);
});

it('given a set request and a revision claim, then it does not send a release notification', function () {
    // Arrange
    Notification::fake();
    Http::fake();

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);

    $requester = User::factory()->create();
    UserGameListEntry::factory()->setRequest()->create(['user_id' => $requester->id, 'game_id' => $game->id]);

    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::Revision,
        'status' => ClaimStatus::Active,
    ]);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    Notification::assertNotSentTo($requester, SetAchievementsPublishedNotification::class);
});

it('given a want to play player and a new set claim, then it queues a release notice', function () {
    // Arrange
    Notification::fake();
    Http::fake();

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);

    $waiter = User::factory()->create();
    UserGameListEntry::factory()->play()->create(['user_id' => $waiter->id, 'game_id' => $game->id]);

    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::NewSet,
        'status' => ClaimStatus::Active,
    ]);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    expect(releaseNoticeCountForClaimTest($waiter, $game))->toEqual(1);
});

it('given a want to play player and a revision claim, then it queues no release notice', function () {
    // Arrange
    Notification::fake();
    Http::fake();

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);

    $waiter = User::factory()->create();
    UserGameListEntry::factory()->play()->create(['user_id' => $waiter->id, 'game_id' => $game->id]);

    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::Revision,
        'status' => ClaimStatus::Active,
    ]);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    expect(releaseNoticeCountForClaimTest($waiter, $game))->toEqual(0);
});

it('given a previous mastery and a revision claim with new achievements, then it sends a revision notification', function () {
    // Arrange
    Notification::fake();
    Http::fake();
    $now = Carbon::now();
    Carbon::setTestNow($now);

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);
    Achievement::factory()->promoted()->create(['game_id' => $game->id]);
    (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($game);
    $achievementSet = $game->gameAchievementSets()->core()->first()?->achievementSet;
    (new CheckForAchievementSetChangesAction())->execute($achievementSet);

    $masterer = User::factory()->create();
    PlayerBadge::factory()->create([
        'user_id' => $masterer->id,
        'award_type' => AwardType::Mastery,
        'award_key' => $game->id,
    ]);

    $now = $now->clone()->addMinutes(10);
    Carbon::setTestNow($now);
    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::Revision,
        'status' => ClaimStatus::Active,
    ]);

    Achievement::factory()->promoted()->create(['game_id' => $game->id]);
    $now = $now->clone()->addDays(1);
    $achievementSet->updated_at = $now;
    $achievementSet->save();
    Carbon::setTestNow($now);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    Notification::assertSentTo($masterer, SetRevisionNotification::class);
});

it('given a previous mastery and a revision claim without new achievements, then it does not send a revision notification', function () {
    // Arrange
    Notification::fake();
    Http::fake();
    $now = Carbon::now();
    Carbon::setTestNow($now);

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);
    Achievement::factory()->promoted()->create(['game_id' => $game->id]);
    (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($game);
    $achievementSet = $game->gameAchievementSets()->core()->first()?->achievementSet;
    (new CheckForAchievementSetChangesAction())->execute($achievementSet);

    $masterer = User::factory()->create();
    PlayerBadge::factory()->create([
        'user_id' => $masterer->id,
        'award_type' => AwardType::Mastery,
        'award_key' => $game->id,
    ]);

    $now = $now->clone()->addMinutes(10);
    Carbon::setTestNow($now);
    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::Revision,
        'status' => ClaimStatus::Active,
    ]);

    // Act
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    Notification::assertNotSentTo($masterer, SetRevisionNotification::class);
});

it('given a previous mastery and a revision claim with new achievements promoted days before the claim was completed, then it sends a revision notification', function () {
    // Arrange
    Notification::fake();
    Http::fake();
    $now = Carbon::now();
    Carbon::setTestNow($now);

    $admin = User::factory()->create();
    $this->actingAs($admin);

    $system = System::factory()->create(['name' => 'Genesis/Mega Drive']);
    $game = Game::factory()->create(['title' => 'Ristar', 'system_id' => $system->id]);
    Achievement::factory()->promoted()->create(['game_id' => $game->id]);
    (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($game);
    $achievementSet = $game->gameAchievementSets()->core()->first()?->achievementSet;
    (new CheckForAchievementSetChangesAction())->execute($achievementSet);

    $masterer = User::factory()->create();
    PlayerBadge::factory()->create([
        'user_id' => $masterer->id,
        'award_type' => AwardType::Mastery,
        'award_key' => $game->id,
    ]);

    $now = $now->clone()->addMinutes(10);
    Carbon::setTestNow($now);
    $claim = AchievementSetClaim::factory()->create([
        'game_id' => $game->id,
        'set_type' => ClaimSetType::Revision,
        'status' => ClaimStatus::Active,
    ]);

    Achievement::factory()->promoted()->create(['game_id' => $game->id]);
    $now = $now->clone()->addDays(1);
    $achievementSet->updated_at = $now;
    $achievementSet->save();
    Carbon::setTestNow($now);

    // This simulates the daily job capturing the new achievements before the claim is completed
    (new CheckForAchievementSetChangesAction())->execute($achievementSet);

    // Act - the completed claim will see the version created above, but should still send the notification
    $now = $now->addDays(1);
    Carbon::setTestNow($now);
    (new UpdateGameClaimAction())->execute($claim, ['status' => ClaimStatus::Complete->value]);

    // Assert
    Notification::assertSentTo($masterer, SetRevisionNotification::class);
});
