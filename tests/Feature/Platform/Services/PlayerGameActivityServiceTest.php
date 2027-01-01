<?php

declare(strict_types=1);

namespace Tests\Feature\Platform\Services;

use App\Enums\PlayerGameActivityEventType;
use App\Enums\PlayerGameActivitySessionType;
use App\Models\AchievementSet;
use App\Models\Game;
use App\Models\GameAchievementSet;
use App\Models\PlayerGame;
use App\Models\PlayerProgressReset;
use App\Models\PlayerSession;
use App\Models\User;
use App\Platform\Actions\AssociateAchievementSetToGameAction;
use App\Platform\Actions\ResumePlayerSessionAction;
use App\Platform\Actions\UnlockPlayerAchievementAction;
use App\Platform\Enums\AchievementSetType;
use App\Platform\Enums\PlayerProgressResetType;
use App\Platform\Services\PlayerGameActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Platform\Concerns\TestsPlayerAchievements;
use Tests\TestCase;

class PlayerGameActivityServiceTest extends TestCase
{
    use RefreshDatabase;
    use TestsPlayerAchievements;

    public function testActivity(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        /** @var Game $game */
        $game = $this->seedGame(achievements: 5, withHash: false);
        $gameAchievementSet = $game->achievementSets()->first();

        // ==== Start session at time1 ====
        $now = Carbon::now()->startOfSecond();
        $time1 = $now->clone()->subMinutes(100);
        Carbon::setTestNow($time1);
        /** @var PlayerSession $playerSession */
        $playerSession = (new ResumePlayerSessionAction())->execute($user, $game);
        $playerSession->duration = (int) $now->diffInMinutes($time1, true);
        $playerSession->save();

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(1, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($playerSession->id, $session['playerSession']->id);
        $this->assertEquals($time1->timestamp, $session['startTime']->timestamp);
        $this->assertEquals($now->timestamp, $session['endTime']->timestamp);
        $this->assertEquals($now->setTimezone('UTC')->toDateTimeString(), $session['endTime']->setTimezone('UTC')->toDateTimeString());
        $this->assertEquals($playerSession->duration * 60, $session['duration']);
        $this->assertEquals(1, count($session['events']));
        $this->assertRichPresenceEvent($session['events'][0], $playerSession->rich_presence, $time1);

        // ==== Unlock one achievement at time2 ====
        $time2 = $time1->clone()->addMinutes(5);
        $ach1 = $game->achievements()->first();
        $this->addHardcoreUnlock($user, $ach1, $time2);
        // UnlockPlayerAchievementAction updates duration to be 'unlock time - created_at'
        $playerSession->refresh();
        $playerSession->duration = (int) $now->diffInMinutes($time1, true);
        $playerSession->save();

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(1, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time1->timestamp, $session['startTime']->timestamp);
        $this->assertEquals($playerSession->duration * 60, $session['duration']);
        $this->assertEquals($now->timestamp, $session['endTime']->timestamp);
        $this->assertEquals($now->setTimezone('UTC')->toDateTimeString(), $session['endTime']->setTimezone('UTC')->toDateTimeString());
        $this->assertEquals(2, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertRichPresenceEvent($session['events'][1], $playerSession->rich_presence, $time2);

        // ==== Unlock two achievements at time3 ====
        $time3 = $time2->clone()->addMinutes(6);
        $ach2 = $game->achievements()->skip(1)->first();
        $this->addHardcoreUnlock($user, $ach2, $time3);
        $ach3 = $game->achievements()->skip(2)->first();
        $this->addHardcoreUnlock($user, $ach3, $time3);
        // UnlockPlayerAchievementAction updates duration to be 'unlock time - created_at'
        $playerSession->refresh();
        $playerSession->duration = (int) $now->diffInMinutes($time1, true);
        $playerSession->save();

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(1, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time1->timestamp, $session['startTime']->timestamp);
        $this->assertEquals($playerSession->duration * 60, $session['duration']);
        $this->assertEquals($now->timestamp, $session['endTime']->timestamp);
        $this->assertEquals($now->setTimezone('UTC')->toDateTimeString(), $session['endTime']->setTimezone('UTC')->toDateTimeString());
        $this->assertEquals(4, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertUnlockEvent($session['events'][1], $ach2->id, $time3, true);
        $this->assertUnlockEvent($session['events'][2], $ach3->id, $time3, true);
        $this->assertRichPresenceEvent($session['events'][3], $playerSession->rich_presence, $time3);

        // ==== Ping updates rich presence ====
        $time4 = $time3->clone()->addMinutes(8);
        $playerSession->refresh();
        $playerSession->rich_presence = "Updated Rich Presence";
        $playerSession->rich_presence_updated_at = $time4;
        $playerSession->duration = (int) $now->diffInMinutes($time1, true);
        $playerSession->save();

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(1, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time1->timestamp, $session['startTime']->timestamp);
        $this->assertEquals($playerSession->duration * 60, $session['duration']);
        $this->assertEquals($now->timestamp, $session['endTime']->timestamp);
        $this->assertEquals($now->setTimezone('UTC')->toDateTimeString(), $session['endTime']->setTimezone('UTC')->toDateTimeString());
        $this->assertEquals(4, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertUnlockEvent($session['events'][1], $ach2->id, $time3, true);
        $this->assertUnlockEvent($session['events'][2], $ach3->id, $time3, true);
        $this->assertRichPresenceEvent($session['events'][3], $playerSession->rich_presence, $time4);

        // ==== New session ====
        $time5 = $time4->clone()->addHours(8);
        Carbon::setTestNow($time5);
        /** @var PlayerSession $playerSession2 */
        $playerSession2 = (new ResumePlayerSessionAction())->execute($user, $game);

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(2, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time1->timestamp, $session['startTime']->timestamp);
        $this->assertEquals($playerSession->duration * 60, $session['duration']);
        $this->assertEquals($now->timestamp, $session['endTime']->timestamp);
        $this->assertEquals($now->setTimezone('UTC')->toDateTimeString(), $session['endTime']->setTimezone('UTC')->toDateTimeString());
        $this->assertEquals(4, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertUnlockEvent($session['events'][1], $ach2->id, $time3, true);
        $this->assertUnlockEvent($session['events'][2], $ach3->id, $time3, true);
        $this->assertRichPresenceEvent($session['events'][3], $playerSession->rich_presence, $time4);
        $session = $activity->sessions[1];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time5->timestamp, $session['startTime']->timestamp);
        $this->assertEquals(60, $session['duration']); // new session always has 1 minute duration
        $this->assertEquals($time5->timestamp, $session['endTime']->timestamp); // actual duration captured by last_played_at - start time
        $this->assertEquals(1, count($session['events']));
        $this->assertRichPresenceEvent($session['events'][0], $playerSession2->rich_presence, $time5);

        // ==== First session no longer exists (before sessions were tracked, or expired) ====
        $playerSession->delete();

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(2, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Reconstructed, $session['type']);
        $this->assertEquals($time2->timestamp, $session['startTime']->timestamp);
        $this->assertEquals((int) $time3->diffInSeconds($time2, true), $session['duration']);
        $this->assertEquals($time3->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(3, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertUnlockEvent($session['events'][1], $ach2->id, $time3, true);
        $this->assertUnlockEvent($session['events'][2], $ach3->id, $time3, true);
        $session = $activity->sessions[1];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time5->timestamp, $session['startTime']->timestamp);
        $this->assertEquals(60, $session['duration']); // new session always has 1 minute duration
        $this->assertEquals($time5->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(1, count($session['events']));
        $this->assertRichPresenceEvent($session['events'][0], $playerSession2->rich_presence, $time5);

        // ==== Manual unlock gets its own session ====
        $time6 = $time4->clone()->addHours(2);
        $ach4 = $game->achievements()->skip(3)->first();
        /** @var User $user2 */
        $user2 = User::factory()->create();
        (new UnlockPlayerAchievementAction())->execute($user, $ach4, true, $time6, unlockedBy: $user2);

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(3, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Reconstructed, $session['type']);
        $this->assertEquals($time2->timestamp, $session['startTime']->timestamp);
        $this->assertEquals((int) $time3->diffInSeconds($time2, true), $session['duration']);
        $this->assertEquals($time3->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(3, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertUnlockEvent($session['events'][1], $ach2->id, $time3, true);
        $this->assertUnlockEvent($session['events'][2], $ach3->id, $time3, true);
        $session = $activity->sessions[1];
        $this->assertEquals(PlayerGameActivitySessionType::ManualUnlock, $session['type']);
        $this->assertEquals($time6->timestamp, $session['startTime']->timestamp);
        $this->assertEquals(0, $session['duration']);
        $this->assertEquals($time6->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(1, count($session['events']));
        $this->assertManualUnlockEvent($session['events'][0], $ach4->id, $time6, true, $user2);
        $session = $activity->sessions[2];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time5->timestamp, $session['startTime']->timestamp);
        $this->assertEquals(60, $session['duration']); // new session always has 1 minute duration
        $this->assertEquals($time5->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(1, count($session['events']));
        $this->assertRichPresenceEvent($session['events'][0], $playerSession2->rich_presence, $time5);

        // ==== Generate summary information ====
        $summary = $activity->summarize();
        // first session is generated, so the achievement time will be the distance between achievements
        // second session has no unlocks, so will only be included in total time calculations.
        $firstSessionDuration = (int) $time3->diffInSeconds($time2, true);
        $adjustment = $firstSessionDuration / 3;
        $this->assertEquals($firstSessionDuration + $adjustment, $summary['achievementPlaytime']);
        $this->assertEquals(1, $summary['achievementSessionCount']);
        $this->assertEquals($adjustment, $summary['generatedSessionAdjustment']);
        $this->assertEquals($firstSessionDuration, $summary['totalUnlockTime']);
        $this->assertEquals($firstSessionDuration + $adjustment + 60, $summary['totalPlaytime']);

        // if player-initiated unlocks were found, the manual unlock should not be captured as the lastUnlock.
        $metrics = $activity->getAchievementSetMetrics($gameAchievementSet);
        $this->assertEquals($time2, $metrics['firstUnlockTimeCasual']);
        $this->assertEquals($time2, $metrics['firstUnlockTimeHardcore']);
        $this->assertEquals($time3, $metrics['lastUnlockTimeCasual']);
        $this->assertEquals($time3, $metrics['lastUnlockTimeHardcore']);

        // ==== Add unlock to second session ====
        $time7 = $time5->clone()->addMinutes(9);
        $ach5 = $game->achievements()->skip(4)->first();
        $this->addHardcoreUnlock($user, $ach5, $time7);
        // UnlockPlayerAchievementAction updates duration to be 'unlock time - created_at'
        $playerSession2->refresh();

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(3, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Reconstructed, $session['type']);
        $this->assertEquals($time2->timestamp, $session['startTime']->timestamp);
        $this->assertEquals((int) $time3->diffInSeconds($time2, true), $session['duration']);
        $this->assertEquals($time3->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(3, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertUnlockEvent($session['events'][1], $ach2->id, $time3, true);
        $this->assertUnlockEvent($session['events'][2], $ach3->id, $time3, true);
        $session = $activity->sessions[1];
        $this->assertEquals(PlayerGameActivitySessionType::ManualUnlock, $session['type']);
        $this->assertEquals($time6->timestamp, $session['startTime']->timestamp);
        $this->assertEquals(0, $session['duration']);
        $this->assertEquals($time6->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(1, count($session['events']));
        $this->assertManualUnlockEvent($session['events'][0], $ach4->id, $time6, true, $user2);
        $session = $activity->sessions[2];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time5->timestamp, $session['startTime']->timestamp);
        $this->assertEquals((int) $time7->diffInSeconds($time5, true), $session['duration']); // new session always has 1 minute duration
        $this->assertEquals($time7->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(2, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach5->id, $time7, true);
        $this->assertRichPresenceEvent($session['events'][1], $playerSession2->rich_presence, $time7);

        // ==== Generate summary information ====
        $summary = $activity->summarize();
        // first session is generated, so the achievement time will be the distance between achievements
        // second session has one unlocks, so will be included in both calculations.
        $firstSessionDuration = (int) $time3->diffInSeconds($time2, true);
        $secondSessionDuration = (int) $time7->diffInSeconds($time5, true);
        $totalDuration = $firstSessionDuration + $secondSessionDuration;
        $adjustment = $totalDuration / 4;
        $this->assertEquals($totalDuration + $adjustment, $summary['achievementPlaytime']);
        $this->assertEquals(2, $summary['achievementSessionCount']);
        $this->assertEquals($adjustment, $summary['generatedSessionAdjustment']);
        $this->assertEquals((int) $time7->diffInSeconds($time2, true), $summary['totalUnlockTime']);
        $this->assertEquals($firstSessionDuration + $adjustment + $secondSessionDuration, $summary['totalPlaytime']);

        // ==== Deleted manual unlocker should still be returned ====
        $user2->delete();

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $this->assertEquals(3, count($activity->sessions));
        $session = $activity->sessions[1];
        $this->assertEquals(PlayerGameActivitySessionType::ManualUnlock, $session['type']);
        $this->assertEquals($time6->timestamp, $session['startTime']->timestamp);
        $this->assertEquals(0, $session['duration']);
        $this->assertEquals($time6->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(1, count($session['events']));
        $this->assertManualUnlockEvent($session['events'][0], $ach4->id, $time6, true, $user2);
    }

    public function testMultisetActivity(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        /** @var Game $game */
        $game = $this->seedGame(withHash: true);
        $gameHash = $game->hashes->first();
        /** @var Game $subsetGame */
        $subsetGame = $this->seedGame(achievements: 5, withHash: false);

        (new AssociateAchievementSetToGameAction())->execute($game, $subsetGame, AchievementSetType::Bonus, "Bonus");
        $subsetAchievementSet = $subsetGame->achievementSets()->first();
        $subsetAchievementSet->achievements_first_published_at = Carbon::now()->subDays(1);
        $subsetAchievementSet->save();

        // ===== Start session at time0 (playing game) =====
        $time0 = Carbon::now()->startOfSecond()->subMinutes(100);
        Carbon::setTestNow($time0);
        (new ResumePlayerSessionAction())->execute($user, $game);

        // ===== play for 15 minutes without any unlocks (have to do in steps to prevent separation) =====
        Carbon::setTestNow($time0->clone()->addMinutes(8));
        (new ResumePlayerSessionAction())->execute($user, $game);

        $time1 = $time0->clone()->addMinutes(15);
        Carbon::setTestNow($time1);
        /** @var PlayerSession $playerSession */
        $playerSession = (new ResumePlayerSessionAction())->execute($user, $game);

        // ===== No subset activity yet =====
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $subsetGame);
        $this->assertEquals(1, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time0->timestamp, $session['startTime']->timestamp);
        $this->assertEquals($time1->diffInMinutes($time0, true) * 60, $session['duration']);
        $this->assertEquals($time1->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(1, count($session['events']));
        $this->assertRichPresenceEvent($session['events'][0], $playerSession->rich_presence, $time1);

        $subsetMetrics = $activity->getAchievementSetMetrics($subsetAchievementSet);
        $this->assertNull($subsetMetrics['firstUnlockTimeCasual']);
        $this->assertNull($subsetMetrics['lastUnlockTimeCasual']);
        $this->assertNull($subsetMetrics['firstUnlockTimeHardcore']);
        $this->assertNull($subsetMetrics['lastUnlockTimeHardcore']);
        $this->assertEquals($time1->diffInMinutes($time0, true) * 60, $subsetMetrics['achievementPlaytimeCasual']);
        $this->assertEquals($time1->diffInMinutes($time0, true) * 60, $subsetMetrics['achievementPlaytimeHardcore']);

        // ==== Unlock one subset achievement at time2 (in hardcore) and one at time3 (in softcore) ====
        $time2 = $time1->clone()->addMinutes(5);
        $ach1 = $subsetGame->achievements()->first();
        $this->addHardcoreUnlock($user, $ach1, $time2, gameHash: $gameHash);

        $time3 = $time2->clone()->addMinutes(3);
        $ach2 = $subsetGame->achievements()->skip(1)->first();
        $this->addCasualUnlock($user, $ach2, $time3, gameHash: $gameHash);

        // ===== play for some extra time without any unlocks =====
        $time4 = $time3->clone()->addMinutes(6);
        Carbon::setTestNow($time4);
        (new ResumePlayerSessionAction())->execute($user, $game);

        // ===== validate =====
        // only one session should exist (for game) - no subset sessions should exist
        $this->assertEquals(1, PlayerSession::where('game_id', $game->id)->count());
        $this->assertEquals(0, PlayerSession::where('game_id', $subsetGame->id)->count());

        // the subset unlocks should be rolled into the parent game session
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $subsetGame);
        $this->assertEquals(1, count($activity->sessions));
        $session = $activity->sessions[0];
        $this->assertEquals(PlayerGameActivitySessionType::Player, $session['type']);
        $this->assertEquals($time0->timestamp, $session['startTime']->timestamp);
        $this->assertEquals($time4->diffInMinutes($time0, true) * 60, $session['duration']);
        $this->assertEquals($time4->timestamp, $session['endTime']->timestamp);
        $this->assertEquals(3, count($session['events']));
        $this->assertUnlockEvent($session['events'][0], $ach1->id, $time2, true);
        $this->assertUnlockEvent($session['events'][1], $ach2->id, $time3, false);
        $this->assertRichPresenceEvent($session['events'][2], $playerSession->rich_presence, $time4);

        $subsetMetrics = $activity->getAchievementSetMetrics($subsetAchievementSet);
        $this->assertEquals($time3, $subsetMetrics['firstUnlockTimeCasual']);
        $this->assertEquals($time3, $subsetMetrics['lastUnlockTimeCasual']);
        $this->assertEquals($time2, $subsetMetrics['firstUnlockTimeHardcore']);
        $this->assertEquals($time2, $subsetMetrics['lastUnlockTimeHardcore']);
        // softcore session continues past last unlock until game is completed
        $this->assertEquals($time4->diffInMinutes($time0, true) * 60, $subsetMetrics['achievementPlaytimeCasual']);
        // hardcore session is assumed to end when a softcore unlock occurs
        $this->assertEquals($time3->diffInMinutes($time0, true) * 60, $subsetMetrics['achievementPlaytimeHardcore']);
    }

    public function testOverlappingMultisetActivity(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        /** @var Game $game */
        $game = $this->seedGame(achievements: 3, withHash: true);
        $gameHash = $game->hashes->first();
        $gameAchievementSet = $game->achievementSets()->first();
        $gameAchievementSet->achievements_first_published_at = Carbon::now()->subDays(40);
        $gameAchievementSet->save();

        /** @var Game $subsetGame */
        $subsetGame = $this->seedGame(achievements: 5, withHash: false);
        (new AssociateAchievementSetToGameAction())->execute($game, $subsetGame, AchievementSetType::Bonus, "Bonus");
        $subsetAchievementSet = $subsetGame->achievementSets()->first();
        $subsetAchievementSet->achievements_first_published_at = Carbon::now()->subDays(1);
        $subsetAchievementSet->save();

        // ===== Start session at time0 (playing game) =====
        $time00 = Carbon::now()->startOfSecond()->subMinutes(100)->startOfHour();
        Carbon::setTestNow($time00);
        (new ResumePlayerSessionAction())->execute($user, $game);

        // ===== play for 15 minutes without any unlocks (have to do in steps to prevent separation) =====
        Carbon::setTestNow($time00->clone()->addMinutes(8));
        (new ResumePlayerSessionAction())->execute($user, $game);

        $time15 = $time00->clone()->addMinutes(15);
        Carbon::setTestNow($time15);

        // ===== unlocking an achievement starts the beat time metric
        $ach0 = $game->achievements()->first();
        $this->addHardcoreUnlock($user, $ach0, $time15);

        // ===== unlocking a subset achievement starts a subset session =====
        $time20 = $time15->clone()->addMinutes(5);
        $ach1 = $subsetGame->achievements()->first();
        $this->addHardcoreUnlock($user, $ach1, $time20);

        // ===== ping for base set extends base set session
        $time22 = $time20->clone()->addMinutes(2);
        Carbon::setTestNow($time22);
        (new ResumePlayerSessionAction())->execute($user, $game);

        // ===== unlocking a subset achievement extends the subset session =====
        $time27 = $time22->clone()->addMinutes(5);
        $ach2 = $subsetGame->achievements()->skip(1)->first();
        $this->addHardcoreUnlock($user, $ach2, $time27);

        // ===== validate =====
        // one session should exist for each the the set and subset
        // the set session should run from $time00 to $time22 (22 minutes)
        // with an unlock at $time1, leaving $time15 to $time22 (7 minutes) of achievement playtime
        // the subset session should run from $time20 to $time27 (7 minutes), all of which is achievement playtime
        // the time from $time20 to $time22 is overlapping and should only be tallied once
        $this->assertEquals(1, PlayerSession::where('game_id', $game->id)->count());
        $this->assertEquals(1, PlayerSession::where('game_id', $subsetGame->id)->count());

        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game, withSubsets: true);

        $summary = $activity->summarize();
        $this->assertEquals(0, $summary['generatedSessionAdjustment']);
        $this->assertEquals(2, $summary['achievementSessionCount']);
        $this->assertEquals($time27->diffInMinutes($time00, true) * 60, $summary['totalPlaytime']);
        $this->assertEquals($time27->diffInMinutes($time15, true) * 60, $summary['totalUnlockTime']);
        $this->assertEquals($time27->diffInMinutes($time00, true) * 60, $summary['achievementPlaytime']);

        $coreSetMetrics = $activity->getAchievementSetMetrics($gameAchievementSet);
        $this->assertEquals($time15, $coreSetMetrics['firstUnlockTimeCasual']);
        $this->assertEquals($time15, $coreSetMetrics['lastUnlockTimeCasual']);
        $this->assertEquals($time15, $coreSetMetrics['firstUnlockTimeHardcore']);
        $this->assertEquals($time15, $coreSetMetrics['lastUnlockTimeHardcore']);
        $this->assertEquals($time27->diffInMinutes($time00, true) * 60, $coreSetMetrics['achievementPlaytimeCasual']);
        $this->assertEquals($time27->diffInMinutes($time00, true) * 60, $coreSetMetrics['achievementPlaytimeHardcore']);

        $subsetMetrics = $activity->getAchievementSetMetrics($subsetAchievementSet);
        $this->assertEquals($time20, $subsetMetrics['firstUnlockTimeCasual']);
        $this->assertEquals($time27, $subsetMetrics['lastUnlockTimeCasual']);
        $this->assertEquals($time20, $subsetMetrics['firstUnlockTimeHardcore']);
        $this->assertEquals($time27, $subsetMetrics['lastUnlockTimeHardcore']);
        $this->assertEquals($time27->diffInMinutes($time00, true) * 60, $subsetMetrics['achievementPlaytimeCasual']);
        $this->assertEquals($time27->diffInMinutes($time00, true) * 60, $subsetMetrics['achievementPlaytimeHardcore']);

        // ===== ping for base set extends base set session (so it's fully encompassing the subset session)
        $time30 = $time27->clone()->addMinutes(3);
        Carbon::setTestNow($time30);
        (new ResumePlayerSessionAction())->execute($user, $game);

        // ===== validate =====
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game, withSubsets: true);

        $summary = $activity->summarize();
        $this->assertEquals(0, $summary['generatedSessionAdjustment']);
        $this->assertEquals(1, $summary['achievementSessionCount']);
        $this->assertEquals($time30->diffInMinutes($time00, true) * 60, $summary['totalPlaytime']);
        $this->assertEquals($time27->diffInMinutes($time15, true) * 60, $summary['totalUnlockTime']);
        $this->assertEquals($time30->diffInMinutes($time00, true) * 60, $summary['achievementPlaytime']);

        $coreSetMetrics = $activity->getAchievementSetMetrics($gameAchievementSet);
        $this->assertEquals($time15, $coreSetMetrics['firstUnlockTimeCasual']);
        $this->assertEquals($time15, $coreSetMetrics['lastUnlockTimeCasual']);
        $this->assertEquals($time15, $coreSetMetrics['firstUnlockTimeHardcore']);
        $this->assertEquals($time15, $coreSetMetrics['lastUnlockTimeHardcore']);
        $this->assertEquals($time30->diffInMinutes($time00, true) * 60, $coreSetMetrics['achievementPlaytimeCasual']);
        $this->assertEquals($time30->diffInMinutes($time00, true) * 60, $coreSetMetrics['achievementPlaytimeHardcore']);

        $subsetMetrics = $activity->getAchievementSetMetrics($subsetAchievementSet);
        $this->assertEquals($time20, $subsetMetrics['firstUnlockTimeCasual']);
        $this->assertEquals($time27, $subsetMetrics['lastUnlockTimeCasual']);
        $this->assertEquals($time20, $subsetMetrics['firstUnlockTimeHardcore']);
        $this->assertEquals($time27, $subsetMetrics['lastUnlockTimeHardcore']);
        $this->assertEquals($time30->diffInMinutes($time00, true) * 60, $subsetMetrics['achievementPlaytimeCasual']);
        $this->assertEquals($time30->diffInMinutes($time00, true) * 60, $subsetMetrics['achievementPlaytimeHardcore']);
    }

    private function assertRichPresenceEvent(array $event, string $message, Carbon $time): void
    {
        $this->assertEquals(PlayerGameActivityEventType::RichPresence, $event['type']);
        $this->assertEquals($message, $event['description']);
        $this->assertEquals($time->timestamp, $event['when']->timestamp);
    }

    private function assertUnlockEvent(array $event, int $achievementId, Carbon $time, bool $hardcore): void
    {
        $this->assertEquals(PlayerGameActivityEventType::Unlock, $event['type']);
        $this->assertEquals($achievementId, $event['id']);
        $this->assertEquals($hardcore, $event['hardcore']);
        $this->assertEquals($time->timestamp, $event['when']->timestamp);
    }

    private function assertManualUnlockEvent(array $event, int $achievementId, Carbon $time, bool $hardcore, User $unlocker): void
    {
        $this->assertUnlockEvent($event, $achievementId, $time, $hardcore);
        $this->assertEquals($unlocker->id, $event['unlocker']->id);
    }

    public function testItShowsSessionsBeforeGameResetWithoutAchievements(): void
    {
        // Arrange
        /** @var User $user */
        $user = User::factory()->create();

        /** @var Game $game */
        $game = $this->seedGame(withHash: false);

        $now = Carbon::now()->startOfSecond();

        // ... create the first session (before reset) - 100 minutes ago ...
        $timeBeforeReset = $now->clone()->subMinutes(100);
        Carbon::setTestNow($timeBeforeReset);

        /** @var PlayerSession $sessionBeforeReset */
        $sessionBeforeReset = (new ResumePlayerSessionAction())->execute($user, $game);
        $sessionBeforeReset->duration = 30;
        $sessionBeforeReset->save();

        // ... create the reset record - 50 minutes ago ...
        $resetTime = $now->clone()->subMinutes(50);
        Carbon::setTestNow($resetTime);
        PlayerProgressReset::create([
            'user_id' => $user->id,
            'type' => PlayerProgressResetType::Game,
            'type_id' => $game->id,
        ]);

        // ... create second session (after reset) - 20 minutes ago ...
        $timeAfterReset = $now->clone()->subMinutes(20);
        Carbon::setTestNow($timeAfterReset);

        /** @var PlayerSession $sessionAfterReset */
        $sessionAfterReset = (new ResumePlayerSessionAction())->execute($user, $game);
        $sessionAfterReset->duration = 15;
        $sessionAfterReset->save();

        // Act
        Carbon::setTestNow($now);
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $summary = $activity->summarize();

        // Assert
        // ... should include both sessions (empty sessions before the reset are still shown) ...
        $this->assertEquals(2, count($activity->sessions));
        $this->assertEquals($sessionBeforeReset->id, $activity->sessions[0]['playerSession']->id);
        $this->assertEquals($sessionAfterReset->id, $activity->sessions[1]['playerSession']->id);
        $this->assertEquals(45 * 60, $summary['totalPlaytime']); // !! 30 + 15 minutes in seconds
    }

    public function testItShowsSessionsBeforeAccountResetWithoutAchievements(): void
    {
        // Arrange
        /** @var User $user */
        $user = User::factory()->create();

        /** @var Game $game */
        $game = $this->seedGame(withHash: false);

        $now = Carbon::now()->startOfSecond();

        // ... create the first session (before reset) - 100 minutes ago ...
        $timeBeforeReset = $now->clone()->subMinutes(100);
        Carbon::setTestNow($timeBeforeReset);

        /** @var PlayerSession $sessionBeforeReset */
        $sessionBeforeReset = (new ResumePlayerSessionAction())->execute($user, $game);
        $sessionBeforeReset->duration = 30;
        $sessionBeforeReset->save();

        // ... create the account reset record - 50 minutes ago ...
        $resetTime = $now->clone()->subMinutes(50);
        Carbon::setTestNow($resetTime);
        PlayerProgressReset::create([
            'user_id' => $user->id,
            'type' => PlayerProgressResetType::Account,
            'type_id' => null,
        ]);

        // ... create second session (after reset) - 20 minutes ago ...
        $timeAfterReset = $now->clone()->subMinutes(20);
        Carbon::setTestNow($timeAfterReset);

        /** @var PlayerSession $sessionAfterReset */
        $sessionAfterReset = (new ResumePlayerSessionAction())->execute($user, $game);
        $sessionAfterReset->duration = 15;
        $sessionAfterReset->save();

        // Act
        Carbon::setTestNow($now);
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);
        $summary = $activity->summarize();

        // Assert
        // ... should include both sessions (empty sessions before the reset are still shown) ...
        $this->assertEquals(2, count($activity->sessions));
        $this->assertEquals($sessionBeforeReset->id, $activity->sessions[0]['playerSession']->id);
        $this->assertEquals($sessionAfterReset->id, $activity->sessions[1]['playerSession']->id);
        $this->assertEquals(45 * 60, $summary['totalPlaytime']); // !! 30 + 15 minutes in seconds
    }

    public function testItShowsSessionsBeforeSubsetGameResetWithoutAchievements(): void
    {
        $now = Carbon::now()->startOfSecond();

        // Arrange
        /** @var User $user */
        $user = User::factory()->create();

        // ... create a main game and subset game ...
        /** @var Game $mainGame */
        $mainGame = $this->seedGame(withHash: false);
        /** @var Game $subsetGame */
        $subsetGame = $this->seedGame(withHash: false);

        // ... create achievement sets and link them ...
        $mainSet = AchievementSet::factory()->create(['achievements_first_published_at' => $now->clone()->subMonths(3)]);
        $subsetSet = AchievementSet::factory()->create(['achievements_first_published_at' => $now->clone()->subMonths(2)]);

        GameAchievementSet::create([
            'game_id' => $mainGame->id,
            'achievement_set_id' => $mainSet->id,
            'type' => AchievementSetType::Core,
        ]);
        GameAchievementSet::create([
            'game_id' => $subsetGame->id,
            'achievement_set_id' => $subsetSet->id,
            'type' => AchievementSetType::Core,
        ]);
        GameAchievementSet::create([
            'game_id' => $mainGame->id,
            'achievement_set_id' => $subsetSet->id, // !! linking subset to root game
            'type' => AchievementSetType::Bonus,
        ]);

        // ... create sessions on both games before reset ...
        $timeBeforeReset = $now->clone()->subMinutes(100);
        Carbon::setTestNow($timeBeforeReset);

        /** @var PlayerSession $mainSessionBeforeReset */
        $mainSessionBeforeReset = (new ResumePlayerSessionAction())->execute($user, $mainGame);
        $mainSessionBeforeReset->duration = 20;
        $mainSessionBeforeReset->save();

        /** @var PlayerSession $subsetSessionBeforeReset */
        $subsetSessionBeforeReset = (new ResumePlayerSessionAction())->execute($user, $subsetGame);
        $subsetSessionBeforeReset->duration = 10;
        $subsetSessionBeforeReset->save();

        // ... reset the subset game - 50 minutes ago ...
        $resetTime = $now->clone()->subMinutes(50);
        Carbon::setTestNow($resetTime);
        PlayerProgressReset::create([
            'user_id' => $user->id,
            'type' => PlayerProgressResetType::Game,
            'type_id' => $subsetGame->id,
        ]);

        // ... create sessions after reset ...
        $timeAfterReset = $now->clone()->subMinutes(20);
        Carbon::setTestNow($timeAfterReset);

        /** @var PlayerSession $mainSessionAfterReset */
        $mainSessionAfterReset = (new ResumePlayerSessionAction())->execute($user, $mainGame);
        $mainSessionAfterReset->duration = 15;
        $mainSessionAfterReset->save();

        /** @var PlayerSession $subsetSessionAfterReset */
        $subsetSessionAfterReset = (new ResumePlayerSessionAction())->execute($user, $subsetGame);
        $subsetSessionAfterReset->duration = 5;
        $subsetSessionAfterReset->save();

        // Act
        Carbon::setTestNow($now);
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $mainGame, withSubsets: true);
        $summary = $activity->summarize();

        // Assert
        // ... should include all sessions (empty sessions before the reset are still shown) ...
        $this->assertEquals(4, count($activity->sessions));

        // ... verify we have all sessions ...
        $sessionIds = collect($activity->sessions)->pluck('playerSession.id')->toArray();
        $this->assertContains($mainSessionAfterReset->id, $sessionIds);
        $this->assertContains($subsetSessionAfterReset->id, $sessionIds);
        $this->assertContains($mainSessionBeforeReset->id, $sessionIds);
        $this->assertContains($subsetSessionBeforeReset->id, $sessionIds);

        // ... total time should be 20 + 15 = 35 minutes ...
        // ... 10 + 5 minutes for subset overlap with base set sessions ...
        $this->assertEquals(35 * 60, $summary['totalPlaytime']); // !! 35 minutes in seconds
    }

    public function testBeatMetricsUseSessionStartWhenPlayerGameCreatedMidSession(): void
    {
        // Arrange
        /** @var User $user */
        $user = User::factory()->create();

        $now = Carbon::now()->startOfSecond();

        /** @var Game $game */
        $game = $this->seedGame(achievements: 3, withHash: false);
        $achievementSet = $game->achievementSets()->first();
        $achievementSet->achievements_first_published_at = $now->clone()->subDays(200);
        $achievementSet->save();

        // ... user starts playing 100 days ago ...
        $sessionStart = $now->clone()->subDays(100);
        Carbon::setTestNow($sessionStart);
        /** @var PlayerSession $playerSession */
        $playerSession = (new ResumePlayerSessionAction())->execute($user, $game);
        $playerSession->duration = 60 * 4; // 4 hours total session
        $playerSession->save();

        // ... unlock an achievement 2 hours into the session ...
        $ach1 = $game->achievements()->first();
        $this->addHardcoreUnlock($user, $ach1, $sessionStart->clone()->addHours(2));

        $playerGameCreatedAt = $sessionStart->clone()->addHours(1);
        $playerGame = $user->playerGames()->where('game_id', $game->id)->first();

        // ... user beats the game 3 hours into the session ...
        $beatenAt = $sessionStart->clone()->addHours(3);
        PlayerGame::where('id', $playerGame->id)->update([
            'created_at' => $playerGameCreatedAt,
            'beaten_hardcore_at' => $beatenAt,
        ]);

        // Act
        Carbon::setTestNow($now);
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $game);

        $achievementSet->load('achievements');
        $playerGame->refresh();

        $beatMetrics = $activity->getBeatProgressMetrics($achievementSet, $playerGame);

        // Assert
        /**
         * The beat time should be calculated from the session start (3 hours),
         * not from when the PlayerGame was created (which would be 2 hours).
         */
        $expectedBeatTime = 3 * 60 * 60; // 3 hours
        $this->assertNotNull($beatMetrics['beatPlaytimeHardcore']);
        $this->assertEquals($expectedBeatTime, $beatMetrics['beatPlaytimeHardcore']);
    }

    public function testSubsetResetDoesNotAffectParentGameMetrics(): void
    {
        // Arrange
        /** @var User $user */
        $user = User::factory()->create();

        $now = Carbon::now()->startOfSecond();

        /** @var Game $parentGame */
        $parentGame = $this->seedGame(achievements: 3, withHash: false);
        $parentAchievementSet = $parentGame->achievementSets()->first();
        $parentAchievementSet->achievements_first_published_at = $now->clone()->subDays(200);
        $parentAchievementSet->save();

        /** @var Game $subsetGame */
        $subsetGame = $this->seedGame(achievements: 2, withHash: false);

        (new AssociateAchievementSetToGameAction())->execute(
            $parentGame,
            $subsetGame,
            AchievementSetType::Bonus,
            "Bonus"
        );
        $subsetAchievementSet = $subsetGame->achievementSets()->first();
        $subsetAchievementSet->achievements_first_published_at = $now->clone()->subDays(200);
        $subsetAchievementSet->save();

        // ... user plays parent game and earns achievements starting 100 days ago ...
        $parentPlayStart = $now->clone()->subDays(100);
        Carbon::setTestNow($parentPlayStart);
        /** @var PlayerSession $parentSession */
        $parentSession = (new ResumePlayerSessionAction())->execute($user, $parentGame);
        $parentSession->duration = 60 * 3; // 3 hours
        $parentSession->save();

        // ... unlock parent game achievements ...
        $parentAch1 = $parentGame->achievements()->first();
        $parentUnlockTime1 = $parentPlayStart->clone()->addHours(1);
        $this->addHardcoreUnlock($user, $parentAch1, $parentUnlockTime1);

        $parentAch2 = $parentGame->achievements()->skip(1)->first();
        $parentUnlockTime2 = $parentPlayStart->clone()->addHours(2);
        $this->addHardcoreUnlock($user, $parentAch2, $parentUnlockTime2);

        // ... user plays subset game and earns achievements 50 days ago ...
        $subsetPlayStart = $now->clone()->subDays(50);
        Carbon::setTestNow($subsetPlayStart);
        /** @var PlayerSession $subsetSession */
        $subsetSession = (new ResumePlayerSessionAction())->execute($user, $subsetGame);
        $subsetSession->duration = 60 * 2; // 2 hours
        $subsetSession->save();

        // ... unlock subset achievements ...
        $subsetAch1 = $subsetGame->achievements()->first();
        $subsetUnlockTime = $subsetPlayStart->clone()->addHours(1);
        $this->addHardcoreUnlock($user, $subsetAch1, $subsetUnlockTime);

        // ... user resets the _subset game_ 10 days ago (should not affect parent metrics) ...
        $resetTime = $now->clone()->subDays(10);
        Carbon::setTestNow($resetTime);
        PlayerProgressReset::create([
            'user_id' => $user->id,
            'type' => PlayerProgressResetType::Game,
            'type_id' => $subsetGame->id,
        ]);

        // Act
        Carbon::setTestNow($now);
        $activity = new PlayerGameActivityService();
        $activity->initialize($user, $parentGame, withSubsets: true);

        $parentAchievementSet->load('achievements');

        $parentMetrics = $activity->getAchievementSetMetrics($parentAchievementSet);

        // Assert
        $this->assertNotNull($parentMetrics['achievementPlaytimeHardcore']);
        $this->assertGreaterThanOrEqual(60 * 60 * 3, $parentMetrics['achievementPlaytimeHardcore']);
    }
}
