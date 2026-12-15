<?php

declare(strict_types=1);

namespace Tests\Feature\Platform\Actions;

use App\Enums\GameHashCompatibility;
use App\Models\Achievement;
use App\Models\Game;
use App\Models\GameAchievementSet;
use App\Models\GameHash;
use App\Models\GameRecentPlayer;
use App\Models\PlayerAchievementSet;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\System;
use App\Models\User;
use App\Platform\Actions\AssociateAchievementSetToGameAction;
use App\Platform\Actions\ResumePlayerSessionAction;
use App\Platform\Actions\UnlockPlayerAchievementAction;
use App\Platform\Actions\UpsertGameCoreAchievementSetFromLegacyFlagsAction;
use App\Platform\Enums\AchievementSetType;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ResumePlayerSessionActionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function testResumePlayerSessionNormal(): void
    {
        $sessionStartAt = Carbon::parse('2025-04-01 12:34:56');
        Carbon::setTestNow($sessionStartAt);

        $user = $this->seedUser();
        $game = $this->seedGame(achievements: 3);
        $gameHash = $game->hashes->first();
        $coreAchievementSet = $game->achievementSets()->where('type', AchievementSetType::Core)->first();
        $coreAchievementSet->achievements_first_published_at = $sessionStartAt->clone()->subDays(5);
        $coreAchievementSet->save();

        // ===== new session =====
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash);

        $playerGame = PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerGame);
        $this->assertEquals($game->achievements_published, $playerGame->achievements_total); // TODO: remove if nothing using, can be queried from related game
        $this->assertEquals(0, $playerGame->achievements_unlocked);
        $this->assertEquals(0, $playerGame->achievements_unlocked_hardcore);
        $this->assertEquals(0, $playerGame->achievements_unlocked_softcore); // (unlocked - unlocked_hardcore); denormalized for distribution graph; remove after graph uses achievement_sets
        $this->assertEquals(0, $playerGame->completion_percentage);
        $this->assertEquals(0, $playerGame->completion_percentage_hardcore);
        $this->assertEquals($sessionStartAt, $playerGame->last_played_at);
        $this->assertEquals(0, $playerGame->playtime_total);
        $this->assertEquals(0, $playerGame->time_to_beat);
        $this->assertEquals(0, $playerGame->time_to_beat_hardcore);
        $this->assertEquals(null, $playerGame->beaten_dates);
        $this->assertEquals(null, $playerGame->beaten_dates_hardcore);
        $this->assertEquals(null, $playerGame->completion_dates);
        $this->assertEquals(null, $playerGame->completion_dates_hardcore);
        $this->assertEquals(null, $playerGame->beaten_at);
        $this->assertEquals(null, $playerGame->beaten_hardcore_at);
        $this->assertEquals(null, $playerGame->completed_at);
        $this->assertEquals(null, $playerGame->completed_hardcore_at);
        $this->assertEquals(null, $playerGame->last_unlock_at); // used as tiebreaker for game rankings; returned by API_GetUserCompletionProgress
        $this->assertEquals(null, $playerGame->last_unlock_hardcore_at); // used as tiebreaker for game rankings
        $this->assertEquals(null, $playerGame->first_unlock_at); // returned by API_GetUserCompletionProgress
        $this->assertEquals($game->points_total, $playerGame->points_total); // TODO: remove if nothing using, can be queried from related game
        $this->assertEquals(0, $playerGame->points);
        $this->assertEquals(0, $playerGame->points_hardcore);
        $this->assertEquals(0, $playerGame->points_weighted);

        $playerSession = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerSession);
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id);
        $this->assertEquals(0, $playerSession->hardcore);
        $this->assertEquals('Playing ' . $game->title, $playerSession->rich_presence);
        $this->assertEquals($sessionStartAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration); // initial session always 1 minute

        $playerAchievementSet = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreAchievementSet->id)
            ->first();
        $this->assertNotNull($playerAchievementSet);
        $this->assertEquals(0, $playerAchievementSet->achievements_unlocked);
        $this->assertEquals(0, $playerAchievementSet->achievements_unlocked_hardcore);
        $this->assertEquals(0, $playerAchievementSet->achievements_unlocked_softcore); // (unlocked - unlocked_hardcore); denormalized for distribution graph
        $this->assertEquals(0, $playerAchievementSet->completion_percentage);
        $this->assertEquals(0, $playerAchievementSet->completion_percentage_hardcore);
        $this->assertEquals(0, $playerAchievementSet->time_taken);
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore);
        $this->assertEquals(null, $playerAchievementSet->completed_at);
        $this->assertEquals(null, $playerAchievementSet->completed_hardcore_at);
        $this->assertEquals(null, $playerAchievementSet->completion_dates);
        $this->assertEquals(null, $playerAchievementSet->completion_dates_hardcore);
        $this->assertEquals(null, $playerAchievementSet->last_unlock_at); // used as tiebreaker for game rankings; returned by API_GetUserCompletionProgress
        $this->assertEquals(null, $playerAchievementSet->last_unlock_hardcore_at); // used as tiebreaker for game rankings
        $this->assertEquals(0, $playerAchievementSet->points);
        $this->assertEquals(0, $playerAchievementSet->points_hardcore);
        $this->assertEquals(0, $playerAchievementSet->points_weighted);

        // ===== first ping at 30 seconds (less than a minute has elapsed, no playtime will be captured) =====
        $firstPingAt = $sessionStartAt->clone()->addSeconds(30);
        Carbon::setTestNow($firstPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Titles');

        $playerGame->refresh();
        $this->assertEquals($firstPingAt, $playerGame->last_played_at);
        $this->assertEquals(0, $playerGame->playtime_total);

        $playerSession->refresh();
        $this->assertEquals('Titles', $playerSession->rich_presence);
        $this->assertEquals($firstPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration);

        $playerAchievementSet->refresh();
        $this->assertEquals(0, $playerAchievementSet->time_taken);
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore);

        // ===== second ping two minutes later, playtime will start to accumulate =====
        $secondPingAt = $firstPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($secondPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Level 1');

        $playerGame->refresh();
        $this->assertEquals($secondPingAt, $playerGame->last_played_at);
        $this->assertEquals(120, $playerGame->playtime_total); // session duration, in seconds

        $playerSession->refresh();
        $this->assertEquals('Level 1', $playerSession->rich_presence);
        $this->assertEquals($secondPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(2, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(150, $playerAchievementSet->time_taken);
        $this->assertEquals(150, $playerAchievementSet->time_taken_hardcore); // hardcore assumed

        // ===== softcore unlock 45 seconds later (implicitly resumes session) =====
        $achievement = $game->achievements->first();
        $firstUnlockAt = $secondPingAt->clone()->addSeconds(45);
        Carbon::setTestNow($firstUnlockAt);
        (new UnlockPlayerAchievementAction())->execute($user, $achievement, false, $firstUnlockAt, null, $gameHash);

        $playerGame->refresh();
        $this->assertEquals($firstUnlockAt, $playerGame->last_played_at);
        $this->assertEquals(195, $playerGame->playtime_total); // unlock time - start time

        $playerSession->refresh();
        $this->assertEquals('Level 1', $playerSession->rich_presence);
        $this->assertEquals($firstUnlockAt, $playerSession->rich_presence_updated_at); // used to keep track of when session was last active, regardless of whether or not rich presence was updated
        $this->assertEquals(3, $playerSession->duration); // floor(195/60)

        $playerAchievementSet->refresh();
        $this->assertEquals(195, $playerAchievementSet->time_taken);
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore); // eliminate hardcore assumption

        // ===== third ping two minutes after second =====
        $thirdPingAt = $secondPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($thirdPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Level 2');

        $playerGame->refresh();
        $this->assertEquals($thirdPingAt, $playerGame->last_played_at);
        $this->assertEquals(255, $playerGame->playtime_total); // ping adjustments always rounded to nearest minute. will be fixed on next unlock

        $playerSession->refresh();
        $this->assertEquals('Level 2', $playerSession->rich_presence);
        $this->assertEquals($thirdPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(4, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(255, $playerAchievementSet->time_taken); // ping adjustments always rounded to nearest minute. will be fixed on next unlock
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore); // hardcore assumed

        // ===== softcore unlock 72 seconds later =====
        $achievement = $game->achievements->skip(1)->first();
        $secondUnlockAt = $thirdPingAt->clone()->addSeconds(72);
        Carbon::setTestNow($secondUnlockAt);
        (new UnlockPlayerAchievementAction())->execute($user, $achievement, false, $secondUnlockAt, null, $gameHash);

        $playerGame->refresh();
        $this->assertEquals($secondUnlockAt, $playerGame->last_played_at);
        $this->assertEquals(342, $playerGame->playtime_total); // unlock time - start time

        $playerSession->refresh();
        $this->assertEquals('Level 2', $playerSession->rich_presence);
        $this->assertEquals($secondUnlockAt, $playerSession->rich_presence_updated_at); // used to keep track of when session was last active, regardless of whether or not rich presence was updated
        $this->assertEquals(5, $playerSession->duration); // floor(195/60)

        $playerAchievementSet->refresh();
        $this->assertEquals(342, $playerAchievementSet->time_taken);
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore); // eliminate hardcore assumption

        // ===== fourth ping two minutes after third =====
        $fourthPingAt = $thirdPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($fourthPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Level 2');

        $playerGame->refresh();
        $this->assertEquals($fourthPingAt, $playerGame->last_played_at);
        $this->assertEquals(402, $playerGame->playtime_total); // ping adjustments always rounded to nearest minute. will be fixed on next unlock

        $playerSession->refresh();
        $this->assertEquals('Level 2', $playerSession->rich_presence);
        $this->assertEquals($fourthPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(6, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(402, $playerAchievementSet->time_taken); // ping adjustments always rounded to nearest minute. will be fixed on next unlock
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore); // hardcore assumed

        // ===== softcore unlock 41 seconds later =====
        $achievement = $game->achievements->skip(2)->first();
        $thirdUnlockAt = $fourthPingAt->clone()->addSeconds(41);
        Carbon::setTestNow($thirdUnlockAt);
        (new UnlockPlayerAchievementAction())->execute($user, $achievement, false, $thirdUnlockAt, null, $gameHash);

        $playerGame->refresh();
        $this->assertEquals($thirdUnlockAt, $playerGame->last_played_at);
        $this->assertEquals(431, $playerGame->playtime_total);

        $playerSession->refresh();
        $this->assertEquals('Level 2', $playerSession->rich_presence);
        $this->assertEquals($thirdUnlockAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(7, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(431, $playerAchievementSet->time_taken); // ping adjustments always rounded to nearest minute. will be fixed on next unlock
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore); // hardcore assumed

        // ===== achievement set stops tracking time when beaten =====
        $fifthPingAt = $fourthPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($fifthPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Victory');

        $playerGame->refresh();
        $this->assertEquals($fifthPingAt, $playerGame->last_played_at);
        $this->assertEquals(491, $playerGame->playtime_total); // ping adjustments always rounded to nearest minute. will be fixed on next unlock

        $playerSession->refresh();
        $this->assertEquals('Victory', $playerSession->rich_presence);
        $this->assertEquals($fifthPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(8, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(431, $playerAchievementSet->time_taken); // set tracking stops when completed
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore); // hardcore assumed
    }

    public function testResumePlayerSessionWithCasualUnlocksAddsNoHardcoreTime(): void
    {
        $sessionStartAt = Carbon::parse('2025-04-01 12:34:56');
        Carbon::setTestNow($sessionStartAt);

        $user = $this->seedUser();
        $game = $this->seedGame(achievements: 3);
        $gameHash = $game->hashes->first();
        $coreAchievementSet = $game->achievementSets()->where('type', AchievementSetType::Core)->first();
        $coreAchievementSet->achievements_first_published_at = $sessionStartAt->clone()->subDays(5);
        $coreAchievementSet->save();

        (new ResumePlayerSessionAction())->execute($user, $game, $gameHash);

        Carbon::setTestNow($sessionStartAt->clone()->addMinutes(2));
        (new ResumePlayerSessionAction())->execute($user, $game, $gameHash, 'Level 1');

        // the session has had only casual unlocks, but the user has more hardcore points than casual points
        $playerSession = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $playerSession->hardcore = false;
        $playerSession->save();
        $user->points = 100;
        $user->points_hardcore = 500;
        $user->save();

        $playerAchievementSet = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreAchievementSet->id)
            ->first();
        $timeTakenBefore = $playerAchievementSet->time_taken;
        $timeTakenHardcoreBefore = $playerAchievementSet->time_taken_hardcore;

        Carbon::setTestNow($sessionStartAt->clone()->addMinutes(5));
        (new ResumePlayerSessionAction())->execute($user, $game, $gameHash, 'Level 2');

        $playerAchievementSet->refresh();
        $this->assertEquals($timeTakenBefore + 180, $playerAchievementSet->time_taken);
        $this->assertEquals($timeTakenHardcoreBefore, $playerAchievementSet->time_taken_hardcore);
    }

    public function testResumeDeveloperSession(): void
    {
        $sessionStartAt = Carbon::parse('2025-04-01 12:34:56');
        Carbon::setTestNow($sessionStartAt);

        $user = $this->seedUser();
        $game = $this->seedGame();
        $gameHash = $game->hashes->first();
        $coreAchievementSet = $game->achievementSets()->where('type', AchievementSetType::Core)->first();

        // ===== new session =====
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash);

        $playerGame = PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerGame);
        $this->assertEquals(0, $playerGame->achievements_unlocked);
        $this->assertEquals(0, $playerGame->achievements_unlocked_hardcore);
        $this->assertEquals(0, $playerGame->completion_percentage);
        $this->assertEquals(0, $playerGame->completion_percentage_hardcore);
        $this->assertEquals($sessionStartAt, $playerGame->last_played_at);
        $this->assertEquals(0, $playerGame->playtime_total);
        $this->assertEquals(0, $playerGame->time_to_beat);
        $this->assertEquals(0, $playerGame->time_to_beat_hardcore);
        $this->assertEquals(null, $playerGame->beaten_dates);
        $this->assertEquals(null, $playerGame->beaten_dates_hardcore);
        $this->assertEquals(null, $playerGame->completion_dates);
        $this->assertEquals(null, $playerGame->completion_dates_hardcore);
        $this->assertEquals(null, $playerGame->beaten_at);
        $this->assertEquals(null, $playerGame->beaten_hardcore_at);
        $this->assertEquals(null, $playerGame->completed_at);
        $this->assertEquals(null, $playerGame->completed_hardcore_at);
        $this->assertEquals(null, $playerGame->last_unlock_at); // used as tiebreaker for game rankings; returned by API_GetUserCompletionProgress
        $this->assertEquals(null, $playerGame->last_unlock_hardcore_at); // used as tiebreaker for game rankings
        $this->assertEquals(null, $playerGame->first_unlock_at); // returned by API_GetUserCompletionProgress
        $this->assertEquals(0, $playerGame->points);
        $this->assertEquals(0, $playerGame->points_hardcore);
        $this->assertEquals(0, $playerGame->points_weighted);

        $playerSession = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerSession);
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id);
        $this->assertEquals(0, $playerSession->hardcore);
        $this->assertEquals('Playing ' . $game->title, $playerSession->rich_presence);
        $this->assertEquals($sessionStartAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration); // initial session always 1 minute

        $playerAchievementSet = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreAchievementSet->id)
            ->first();
        $this->assertNotNull($playerAchievementSet);
        $this->assertEquals(0, $playerAchievementSet->achievements_unlocked);
        $this->assertEquals(0, $playerAchievementSet->achievements_unlocked_hardcore);
        $this->assertEquals(0, $playerAchievementSet->achievements_unlocked_softcore); // (unlocked - unlocked_hardcore); denormalized for distribution graph
        $this->assertEquals(0, $playerAchievementSet->completion_percentage);
        $this->assertEquals(0, $playerAchievementSet->completion_percentage_hardcore);
        $this->assertEquals(0, $playerAchievementSet->time_taken);
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore);
        $this->assertEquals(null, $playerAchievementSet->completed_at);
        $this->assertEquals(null, $playerAchievementSet->completed_hardcore_at);
        $this->assertEquals(null, $playerAchievementSet->completion_dates);
        $this->assertEquals(null, $playerAchievementSet->completion_dates_hardcore);
        $this->assertEquals(null, $playerAchievementSet->last_unlock_at); // used as tiebreaker for game rankings; returned by API_GetUserCompletionProgress
        $this->assertEquals(null, $playerAchievementSet->last_unlock_hardcore_at); // used as tiebreaker for game rankings
        $this->assertEquals(0, $playerAchievementSet->points);
        $this->assertEquals(0, $playerAchievementSet->points_hardcore);
        $this->assertEquals(0, $playerAchievementSet->points_weighted);

        // ===== first ping at 30 seconds (less than a minute has elapsed, no playtime will be captured) =====
        $firstPingAt = $sessionStartAt->clone()->addSeconds(30);
        Carbon::setTestNow($firstPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Developing Achievements');

        $playerGame->refresh();
        $this->assertEquals($firstPingAt, $playerGame->last_played_at);
        $this->assertEquals(0, $playerGame->playtime_total);

        $playerSession->refresh();
        $this->assertEquals('Developing Achievements', $playerSession->rich_presence);
        $this->assertEquals($firstPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration);

        $playerAchievementSet->refresh();
        $this->assertEquals(0, $playerAchievementSet->time_taken);
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore);

        // ===== second ping two minutes later, playtime will start to accumulate =====
        $secondPingAt = $firstPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($secondPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Developing Achievements');

        $playerGame->refresh();
        $this->assertEquals($secondPingAt, $playerGame->last_played_at);
        $this->assertEquals(120, $playerGame->playtime_total); // session duration, in seconds

        $playerSession->refresh();
        $this->assertEquals('Developing Achievements', $playerSession->rich_presence);
        $this->assertEquals($secondPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(2, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(0, $playerAchievementSet->time_taken); // no time logged on set until achievements published
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore);

        // ===== third ping two minutes after second =====
        $thirdPingAt = $secondPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($thirdPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Developing Achievements');

        $playerGame->refresh();
        $this->assertEquals($thirdPingAt, $playerGame->last_played_at);
        $this->assertEquals(240, $playerGame->playtime_total); // ping adjustments always rounded to nearest minute. will be fixed on next unlock

        $playerSession->refresh();
        $this->assertEquals('Developing Achievements', $playerSession->rich_presence);
        $this->assertEquals($thirdPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(4, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(0, $playerAchievementSet->time_taken);
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore);

        // ===== simulate achievements published (no achievements actually exist) =====
        $publishedAt = $thirdPingAt->clone()->addSeconds(21);
        Carbon::setTestNow($publishedAt);
        $coreAchievementSet->achievements_first_published_at = $publishedAt;
        $coreAchievementSet->save();

        // ===== fourth ping two minutes after third (player achievement set should start tracking time now) =====
        $fourthPingAt = $thirdPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($fourthPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Developing Achievements');

        $playerGame->refresh();
        $this->assertEquals($fourthPingAt, $playerGame->last_played_at);
        $this->assertEquals(360, $playerGame->playtime_total);

        $playerSession->refresh();
        $this->assertEquals('Developing Achievements', $playerSession->rich_presence);
        $this->assertEquals($fourthPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(6, $playerSession->duration); // session duration, in minutes

        $playerAchievementSet->refresh();
        $this->assertEquals(120, $playerAchievementSet->time_taken); // ping adjustments always rounded to nearest minute.
        $this->assertEquals(0, $playerAchievementSet->time_taken_hardcore);
    }

    public function testResumePlayerSessionBackdated(): void
    {
        $firstSessionStartAt = Carbon::parse('2025-04-01 12:34:56');

        $user = $this->seedUser();
        $game = $this->seedGame(achievements: 3);
        $gameHash = $game->hashes->first();
        $coreAchievementSet = $game->achievementSets()->where('type', AchievementSetType::Core)->first();
        $coreAchievementSet->achievements_first_published_at = $firstSessionStartAt->clone()->subDays(5);
        $coreAchievementSet->save();

        // ===== first session =====
        Carbon::setTestNow($firstSessionStartAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash);

        // ===== second session =====
        // 90 minutes later will create a separate session - this is meant to mimic a network loss of 90 minutes
        $secondSessionStartAt = $firstSessionStartAt->clone()->addMinutes(90);
        Carbon::setTestNow($secondSessionStartAt);
        $action->execute($user, $game, $gameHash);

        $this->assertEquals(2, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count());

        // ===== backdated session activity should be merged into older session =====
        $backdateAt = $firstSessionStartAt->clone()->addMinutes(15);
        $action->execute($user, $game, $gameHash, timestamp: $backdateAt);

        $this->assertEquals(2, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count());

        $playerSession = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->orderBy('created_at')->first();
        $this->assertNotNull($playerSession);
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id);
        $this->assertEquals(0, $playerSession->hardcore);
        $this->assertEquals('Playing ' . $game->title, $playerSession->rich_presence);
        $this->assertEquals($firstSessionStartAt, $playerSession->created_at);
        $this->assertEquals(15, $playerSession->duration);

        // ===== backdated session predates oldest session =====
        $backdateAt = $firstSessionStartAt->clone()->subMinutes(15);
        $action->execute($user, $game, $gameHash, timestamp: $backdateAt);

        $this->assertEquals(3, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count());

        $playerSession = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->orderBy('created_at')->first();
        $this->assertNotNull($playerSession);
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id);
        $this->assertEquals(0, $playerSession->hardcore);
        $this->assertEquals('Playing ' . $game->title, $playerSession->rich_presence);
        $this->assertEquals($backdateAt, $playerSession->created_at);
        $this->assertEquals(1, $playerSession->duration);

        // ===== backdated session more than four hours outside session will generate a new session =====
        $thirdSessionAt = $secondSessionStartAt->clone()->addHours(6);
        Carbon::setTestNow($thirdSessionAt);

        $secondBackdateAt = $thirdSessionAt->clone()->subMinutes(60);
        $latestSession = PlayerSession::query()
            ->where('user_id', $user->id)
            ->where('game_id', $game->id)
            ->where('created_at', '<', $secondBackdateAt)
            ->orderByDesc('id')
            ->first();
        $action->execute($user, $game, $gameHash, timestamp: $secondBackdateAt);

        $this->assertEquals(4, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count());

        $latestSessionRefreshed = PlayerSession::find($latestSession->id);
        $this->assertEquals($latestSession->updated_at, $latestSessionRefreshed->updated_at);
        $this->assertEquals($latestSession->duration, $latestSessionRefreshed->duration);
    }

    public function testResumePlayerSessionMultiDisc(): void
    {
        // this test mimicks the first part of testResumePlayerSessionNormal, but all calls
        // after the first use a secondary hash of a multi-disc game. The session should be
        // maintained and continue to point at the first hash.

        $sessionStartAt = Carbon::parse('2025-04-01 12:34:56');
        Carbon::setTestNow($sessionStartAt);

        $user = $this->seedUser();
        $game = $this->seedGame(achievements: 3);
        $gameHash = $game->hashes->first();
        $gameHash2 = GameHash::create([
            'game_id' => $game->id,
            'system_id' => $game->system_id,
            'compatibility' => GameHashCompatibility::Compatible,
            'md5' => fake()->md5(),
            'name' => $gameHash->name . ' (disc 2)',
            'description' => 'hash_' . $game->id,
        ]);
        $gameHash->name .= ' (disc 1)';
        $gameHash->save();
        $coreAchievementSet = $game->achievementSets()->where('type', AchievementSetType::Core)->first();
        $coreAchievementSet->achievements_first_published_at = $sessionStartAt->clone()->subDays(5);
        $coreAchievementSet->save();

        $this->assertEquals(true, $gameHash->isMultiDiscGameHash());
        $this->assertEquals(true, $gameHash2->isMultiDiscGameHash());

        // ===== new session =====
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash);

        $playerGame = PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerGame);

        $playerSession = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerSession);
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id);
        $this->assertEquals(0, $playerSession->hardcore);
        $this->assertEquals('Playing ' . $game->title, $playerSession->rich_presence);
        $this->assertEquals($sessionStartAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration); // initial session always 1 minute

        $playerAchievementSet = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreAchievementSet->id)
            ->first();
        $this->assertNotNull($playerAchievementSet);

        // ===== first ping at 30 seconds (less than a minute has elapsed, no playtime will be captured) =====
        $firstPingAt = $sessionStartAt->clone()->addSeconds(30);
        Carbon::setTestNow($firstPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash2, 'Titles');

        $playerSession->refresh();
        $this->assertEquals('Titles', $playerSession->rich_presence);
        $this->assertEquals($firstPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration);
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id); // original hash association should be kept
        $this->assertEquals(1, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count()); // only original session should exist

        // ===== second ping two minutes later, playtime will start to accumulate =====
        $secondPingAt = $firstPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($secondPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Level 1');

        $playerSession->refresh();
        $this->assertEquals('Level 1', $playerSession->rich_presence);
        $this->assertEquals($secondPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(2, $playerSession->duration); // session duration, in minutes
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id); // original hash association should be kept
        $this->assertEquals(1, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count()); // only original session should exist

        // ===== softcore unlock 45 seconds later (implicitly resumes session) =====
        $achievement = $game->achievements->first();
        $firstUnlockAt = $secondPingAt->clone()->addSeconds(45);
        Carbon::setTestNow($firstUnlockAt);
        (new UnlockPlayerAchievementAction())->execute($user, $achievement, false, $firstUnlockAt, null, $gameHash);

        $playerSession->refresh();
        $this->assertEquals('Level 1', $playerSession->rich_presence);
        $this->assertEquals($firstUnlockAt, $playerSession->rich_presence_updated_at); // used to keep track of when session was last active, regardless of whether or not rich presence was updated
        $this->assertEquals(3, $playerSession->duration); // floor(195/60)
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id); // original hash association should be kept
        $this->assertEquals(1, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count()); // only original session should exist

        // ===== third ping two minutes after second =====
        $thirdPingAt = $secondPingAt->clone()->addMinutes(2);
        Carbon::setTestNow($thirdPingAt);
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash, 'Level 2');

        $playerSession->refresh();
        $this->assertEquals('Level 2', $playerSession->rich_presence);
        $this->assertEquals($thirdPingAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(4, $playerSession->duration); // session duration, in minutes
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id); // original hash association should be kept
        $this->assertEquals(1, PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->count()); // only original session should exist
    }

    public function testResumePlayerSessionMultiVersion(): void
    {
        // switching between versions should create separate sessions.

        $sessionStartAt = Carbon::parse('2025-04-01 12:34:56');
        Carbon::setTestNow($sessionStartAt);

        $user = $this->seedUser();
        $game = $this->seedGame(achievements: 3);
        $gameHash = $game->hashes->first();
        $gameHash2 = GameHash::create([
            'game_id' => $game->id,
            'system_id' => $game->system_id,
            'compatibility' => GameHashCompatibility::Compatible,
            'md5' => fake()->md5(),
            'name' => $gameHash->name . ' (JP)',
            'description' => 'hash_' . $game->id,
        ]);
        $gameHash->name .= ' (US)';
        $gameHash->save();
        $coreAchievementSet = $game->achievementSets()->where('type', AchievementSetType::Core)->first();
        $coreAchievementSet->achievements_first_published_at = $sessionStartAt->clone()->subDays(5);
        $coreAchievementSet->save();

        $this->assertEquals(false, $gameHash->isMultiDiscGameHash());
        $this->assertEquals(false, $gameHash2->isMultiDiscGameHash());

        // ===== new session (US) =====
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash);

        $playerGame = PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerGame);

        $playerSession = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->first();
        $this->assertNotNull($playerSession);
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id);
        $this->assertEquals(0, $playerSession->hardcore);
        $this->assertEquals('Playing ' . $game->title, $playerSession->rich_presence);
        $this->assertEquals($sessionStartAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration); // initial session always 1 minute

        $playerAchievementSet = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreAchievementSet->id)
            ->first();
        $this->assertNotNull($playerAchievementSet);

        // ===== new session (JP) =====
        $newSessionStartAt = $sessionStartAt->clone()->addSeconds(90);
        Carbon::setTestNow($newSessionStartAt);

        $action->execute($user, $game, $gameHash2);

        // existing game and achievement set should be extended
        $this->assertEquals(1, PlayerAchievementSet::where('user_id', $user->id)->where('achievement_set_id', $coreAchievementSet->id)->count());
        $this->assertEquals(1, PlayerGame::where('user_id', $user->id)->where('game_id', $game->id)->count());
        $playerGame->refresh();
        $this->assertEquals($newSessionStartAt, $playerGame->last_played_at);

        // if a user loads an alternate hash for non-multidisc game, it should start a second session
        $playerSessions = PlayerSession::where('user_id', $user->id)->where('game_id', $game->id)->get();
        $this->assertEquals(2, $playerSessions->count());

        $playerSession = $playerSessions->first();
        $this->assertEquals($gameHash->id, $playerSession->game_hash_id);
        $this->assertEquals($sessionStartAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration); // initial session always 1 minute

        $playerSession = $playerSessions->get(1);
        $this->assertEquals($gameHash2->id, $playerSession->game_hash_id);
        $this->assertEquals($newSessionStartAt, $playerSession->rich_presence_updated_at);
        $this->assertEquals(1, $playerSession->duration); // initial session always 1 minute
    }

    public function testGameRecentPlayerUpdatedWhenPresenceIsEmpty(): void
    {
        /**
         * This test verifies that users playing games without RP scripts
         * (or with empty RP) remain visible in the active players list.
         * GameRecentPlayer's rich_presence_updated_at should be updated even
         * when no presence is sent.
         */
        $sessionStartAt = Carbon::parse('2025-04-01 12:00:00');
        Carbon::setTestNow($sessionStartAt);

        $user = $this->seedUser();
        $game = $this->seedGame();
        $gameHash = $game->hashes->first();

        // ... start a new session (no presence provided, simulating StartSessionAction) ...
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $game, $gameHash);

        // ... verify GameRecentPlayer was created with default presence ...
        $gameRecentPlayer = GameRecentPlayer::where('user_id', $user->id)
            ->where('game_id', $game->id)
            ->first();
        $this->assertNotNull($gameRecentPlayer);
        $this->assertEquals('Playing ' . $game->title, $gameRecentPlayer->rich_presence);
        $this->assertEquals($sessionStartAt, $gameRecentPlayer->rich_presence_updated_at);

        // ... simulate the user closing and reopening the emulator 2 minutes later ...
        $reopenAt = $sessionStartAt->clone()->addMinutes(2);
        Carbon::setTestNow($reopenAt);
        $action->execute($user, $game, $gameHash, null);

        // ... verify the GameRecentPlayer timestamp was updated even though no presence was sent ...
        $gameRecentPlayer->refresh();
        $this->assertEquals($reopenAt, $gameRecentPlayer->rich_presence_updated_at);
        $this->assertEquals('Playing ' . $game->title, $gameRecentPlayer->rich_presence);

        // ... simulate a ping 2 minutes later with empty presence (the game has no RP script) ...
        $pingAt = $reopenAt->clone()->addMinutes(2);
        Carbon::setTestNow($pingAt);
        $action->execute($user, $game, $gameHash, null);

        // ... verify the timestamp was updated again ...
        $gameRecentPlayer->refresh();
        $this->assertEquals($pingAt, $gameRecentPlayer->rich_presence_updated_at);
        $this->assertEquals('Playing ' . $game->title, $gameRecentPlayer->rich_presence);

        // ... verify the user's rich_presence_updated_at was also updated ...
        $user->refresh();
        $this->assertEquals($pingAt, $user->rich_presence_updated_at);
    }

    public function testItUpdatesTimeTakenForAllResolvedAchievementSets(): void
    {
        $sessionStartAt = Carbon::parse('2025-04-01 12:00:00');
        Carbon::setTestNow($sessionStartAt);

        // set up the base game with a core achievement set
        $system = System::factory()->create();
        $baseGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->count(3)->create(['game_id' => $baseGame->id]);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);

        // set up the bonus game
        $bonusGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->count(2)->create(['game_id' => $bonusGame->id]);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($bonusGame);

        // associate the bonus game as a bonus set on the base game
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $bonusGame, AchievementSetType::Bonus, 'Bonus');

        // mark achievements as published so time tracking is enabled
        $coreSet = GameAchievementSet::where('game_id', $baseGame->id)
            ->where('type', AchievementSetType::Core)
            ->first();
        $coreSet->achievementSet->achievements_first_published_at = $sessionStartAt->clone()->subDays(5);
        $coreSet->achievementSet->save();

        $bonusSet = GameAchievementSet::where('game_id', $baseGame->id)
            ->where('type', AchievementSetType::Bonus)
            ->first();
        $bonusSet->achievementSet->achievements_first_published_at = $sessionStartAt->clone()->subDays(5);
        $bonusSet->achievementSet->save();

        // create a hash for the base game
        $gameHash = GameHash::factory()->create(['game_id' => $baseGame->id]);

        // create a user with multiset enabled
        $user = User::factory()->create(['preferences_bitfield' => 8439]);

        // ===== start a new session =====
        $action = new ResumePlayerSessionAction();
        $action->execute($user, $baseGame, $gameHash);

        // the core PlayerAchievementSet is created automatically
        $corePlayerSet = PlayerAchievementSet::where('user_id', $user->id)
            ->where('achievement_set_id', $coreSet->achievement_set_id)
            ->first();
        $this->assertNotNull($corePlayerSet);

        $bonusPlayerSet = PlayerAchievementSet::create([
            'user_id' => $user->id,
            'achievement_set_id' => $bonusSet->achievement_set_id,
            'time_taken' => 0,
            'time_taken_hardcore' => 0,
        ]);

        // ensure playtime_total > 0 so extendPlayTime is called instead of the metrics job
        $playerGame = PlayerGame::where('user_id', $user->id)->where('game_id', $baseGame->id)->first();
        $playerGame->playtime_total = 60; // 1 minute
        $playerGame->save();

        $corePlayerSet->time_taken = 0;
        $corePlayerSet->time_taken_hardcore = 0;
        $corePlayerSet->save();
        $bonusPlayerSet->time_taken = 0;
        $bonusPlayerSet->time_taken_hardcore = 0;
        $bonusPlayerSet->save();

        // ===== ping two minutes later to extend the play time =====
        $pingAt = $sessionStartAt->clone()->addMinutes(2);
        Carbon::setTestNow($pingAt);

        $action->execute($user, $baseGame, $gameHash, 'Playing the game');

        // verify time_taken was updated for the core set
        $corePlayerSet->refresh();
        $this->assertGreaterThan(0, $corePlayerSet->time_taken);

        // verify time_taken was updated for the bonus set
        $bonusPlayerSet->refresh();
        $this->assertGreaterThan(0, $bonusPlayerSet->time_taken);

        // both sets should have the same time_taken since they're played simultaneously
        $this->assertEquals($corePlayerSet->time_taken, $bonusPlayerSet->time_taken);
    }
}
