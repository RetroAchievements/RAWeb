<?php

declare(strict_types=1);

namespace Tests\Feature\Platform\Actions;

use App\Models\Game;
use App\Models\PlayerStat;
use App\Models\PlayerStatRanking;
use App\Models\System;
use App\Models\User;
use App\Platform\Actions\UpdatePlayerBeatenGamesStatsAction;
use App\Platform\Enums\PlayerStatType;
use App\Platform\Enums\UnlockMode;
use App\Platform\Events\PlayerBeatenGamesStatsUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Platform\Concerns\TestsPlayerBadges;
use Tests\TestCase;

class UpdatePlayerBeatenGamesStatsActionTest extends TestCase
{
    use RefreshDatabase;
    use TestsPlayerBadges;

    public function testItUpsertsNothingIfNoPlayerGames(): void
    {
        $user = User::factory()->create();

        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        $userStats = PlayerStat::where('user_id', $user->id)->get();
        $this->assertCount(0, $userStats);
    }

    public function testItUpsertsNothingIfOnlySoftcoreBeatenPlayerGames(): void
    {
        // Arrange
        $user = User::factory()->create();
        $system = System::factory()->create();
        $games = Game::factory()->count(3)->create(['system_id' => $system->id]);

        $this->addGameBeatenAward($user, $games->get(0), UnlockMode::Casual);
        $this->addGameBeatenAward($user, $games->get(1), UnlockMode::Casual);
        $this->addGameBeatenAward($user, $games->get(2), UnlockMode::Casual);

        // Act
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        $userStats = PlayerStat::where('user_id', $user->id)->get();
        $this->assertCount(0, $userStats);
    }

    public function testItUpsertsStatsIfHardcoreBeatenPlayerGames(): void
    {
        // Arrange
        $user = User::factory()->create();
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id, 'title' => 'Super Mario Bros.']);

        $this->addGameBeatenAward($user, $game, UnlockMode::Hardcore, Carbon::create(2023, 1, 1));

        // Act
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        $userStats = PlayerStat::where('user_id', $user->id)->get();

        // Two rows are added for overall retail and system-specific retail.
        $this->assertCount(2, $userStats);

        $overallStats = $userStats->whereNull('system_id')->first();
        $this->assertEquals($user->id, $overallStats->user_id);
        $this->assertEquals($game->id, $overallStats->last_game_id);
        $this->assertEquals(PlayerStatType::GamesBeatenHardcoreRetail, $overallStats->type);
        $this->assertEquals(1, $overallStats->value);
        $this->assertEquals(Carbon::create(2023, 1, 1), $overallStats->stat_updated_at);

        $systemStats = $userStats->whereNotNull('system_id')->first();
        $this->assertEquals($system->id, $systemStats->system_id);
        $this->assertEquals($user->id, $systemStats->user_id);
        $this->assertEquals($game->id, $systemStats->last_game_id);
        $this->assertEquals(PlayerStatType::GamesBeatenHardcoreRetail, $systemStats->type);
        $this->assertEquals(1, $systemStats->value);
        $this->assertEquals(Carbon::create(2023, 1, 1), $systemStats->stat_updated_at);
    }

    public function testItUpsertsDifferentTypesOfStats(): void
    {
        // Arrange
        $users = User::factory()->count(3)->create();
        $systems = System::factory()->count(2)->create();

        $gameRetail = Game::factory()->create(['system_id' => $systems->get(0)->id, 'title' => 'Super Mario Bros.']);
        $gameDemo = Game::factory()->create(['system_id' => $systems->get(0)->id, 'title' => '~Demo~ Game']);
        $gameHack = Game::factory()->create(['system_id' => $systems->get(1)->id, 'title' => '~Hack~ Game']);

        foreach ($users as $index => $user) {
            $this->addGameBeatenAward($user, $gameRetail, UnlockMode::Hardcore, Carbon::create(2022, $index + 1, 1));
            $this->addGameBeatenAward($user, $gameDemo, UnlockMode::Hardcore, Carbon::create(2022, $index + 1, 1)->addDays(10));
            $this->addGameBeatenAward($user, $gameHack, UnlockMode::Hardcore, Carbon::create(2022, $index + 1, 1)->addDays(20));
        }

        // Act
        foreach ($users as $user) {
            (new UpdatePlayerBeatenGamesStatsAction())->execute($user);
        }

        // Assert
        $userOneStats = PlayerStat::where('user_id', $users->get(0)->id)->get();
        $this->assertCount(6, $userOneStats);
        $this->assertPlayerStatDetails($userOneStats, $gameRetail->id, $systems->get(0)->id, Carbon::create(2022, 1, 1));
        $this->assertPlayerStatDetails($userOneStats, $gameDemo->id, $systems->get(0)->id, Carbon::create(2022, 1, 1)->addDays(10));
        $this->assertPlayerStatDetails($userOneStats, $gameHack->id, $systems->get(1)->id, Carbon::create(2022, 1, 1)->addDays(20));
        $this->assertPlayerStatDetails($userOneStats, $gameRetail->id, null, Carbon::create(2022, 1, 1), true);
        $this->assertPlayerStatDetails($userOneStats, $gameDemo->id, null, Carbon::create(2022, 1, 1)->addDays(10), true);
        $this->assertPlayerStatDetails($userOneStats, $gameHack->id, null, Carbon::create(2022, 1, 1)->addDays(20), true);

        $userTwoStats = PlayerStat::where('user_id', $users->get(1)->id)->get();
        $this->assertCount(6, $userTwoStats);
        $this->assertPlayerStatDetails($userTwoStats, $gameRetail->id, $systems->get(0)->id, Carbon::create(2022, 2, 1));
        $this->assertPlayerStatDetails($userTwoStats, $gameDemo->id, $systems->get(0)->id, Carbon::create(2022, 2, 1)->addDays(10));
        $this->assertPlayerStatDetails($userTwoStats, $gameHack->id, $systems->get(1)->id, Carbon::create(2022, 2, 1)->addDays(20));
        $this->assertPlayerStatDetails($userTwoStats, $gameRetail->id, null, Carbon::create(2022, 2, 1), true);
        $this->assertPlayerStatDetails($userTwoStats, $gameDemo->id, null, Carbon::create(2022, 2, 1)->addDays(10), true);
        $this->assertPlayerStatDetails($userTwoStats, $gameHack->id, null, Carbon::create(2022, 2, 1)->addDays(20), true);

        $userThreeStats = PlayerStat::where('user_id', $users->get(2)->id)->get();
        $this->assertCount(6, $userThreeStats);
        $this->assertPlayerStatDetails($userThreeStats, $gameRetail->id, $systems->get(0)->id, Carbon::create(2022, 3, 1));
        $this->assertPlayerStatDetails($userThreeStats, $gameDemo->id, $systems->get(0)->id, Carbon::create(2022, 3, 1)->addDays(10));
        $this->assertPlayerStatDetails($userThreeStats, $gameHack->id, $systems->get(1)->id, Carbon::create(2022, 3, 1)->addDays(20));
        $this->assertPlayerStatDetails($userThreeStats, $gameRetail->id, null, Carbon::create(2022, 3, 1), true);
        $this->assertPlayerStatDetails($userThreeStats, $gameDemo->id, null, Carbon::create(2022, 3, 1)->addDays(10), true);
        $this->assertPlayerStatDetails($userThreeStats, $gameHack->id, null, Carbon::create(2022, 3, 1)->addDays(20), true);
    }

    public function testItDoesntAddStatsForUntrackedUsers(): void
    {
        // Arrange
        $untrackedUser = User::factory()->create(['unranked_at' => now()]);
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id, 'title' => 'Super Mario Bros.']);

        $this->addGameBeatenAward($untrackedUser, $game, UnlockMode::Hardcore, Carbon::create(2023, 1, 1));

        // Act
        (new UpdatePlayerBeatenGamesStatsAction())->execute($untrackedUser);

        // Assert
        $userStats = PlayerStat::where('user_id', $untrackedUser->id)->get();
        $this->assertCount(0, $userStats);
    }

    public function testItPurgesUntrackedUserStats(): void
    {
        // Arrange
        $user = User::factory()->create(); // Initially tracked
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $this->addGameBeatenAward($user, $game, UnlockMode::Hardcore);

        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        $user->unranked_at = now();
        $user->save();

        // Act
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        $userStats = PlayerStat::where('user_id', $user->id)->get();
        $this->assertCount(0, $userStats);
        $this->assertFalse(PlayerStatRanking::where('user_id', $user->id)->exists());
    }

    public function testItHandlesHomebrewSystems(): void
    {
        // Arrange
        $user = User::factory()->create();

        $homebrewSystemOne = System::factory()->create(['id' => 71]);
        $homebrewSystemTwo = System::factory()->create(['id' => 72]);
        $homebrewSystemThree = System::factory()->create(['id' => 80]);

        $gameOne = Game::factory()->create(['system_id' => $homebrewSystemOne->id]);
        $gameTwo = Game::factory()->create(['system_id' => $homebrewSystemTwo->id]);
        $gameThree = Game::factory()->create(['system_id' => $homebrewSystemThree->id]);

        $this->addGameBeatenAward($user, $gameOne, UnlockMode::Hardcore);
        $this->addGameBeatenAward($user, $gameTwo, UnlockMode::Hardcore);
        $this->addGameBeatenAward($user, $gameThree, UnlockMode::Hardcore);

        // Act
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        $userRetailStats = PlayerStat::where('user_id', $user->id)->where('type', 'games_beaten_hardcore_retail')->get();
        $userHomebrewStats = PlayerStat::where('user_id', $user->id)->where('type', 'games_beaten_hardcore_homebrew')->get();

        $this->assertCount(0, $userRetailStats);
        $this->assertCount(4, $userHomebrewStats);
    }

    public function testItZeroesStatsWhenResettingBeatenGameAchievements(): void
    {
        // Arrange
        $user = User::factory()->create();
        $system = System::factory()->create();
        $game = Game::factory()->create([
            'system_id' => $system->id,
            'title' => 'Super Mario Bros.',
        ]);

        // ... add a hardcore beaten game award ...
        $this->addGameBeatenAward($user, $game, UnlockMode::Hardcore, Carbon::create(2023, 1, 1));

        // ... make the initial update to create the player's stats ...
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // ... before moving on, verify the initial state shows 1 game beaten ...
        $initialStats = PlayerStat::where('user_id', $user->id)->get();
        $this->assertCount(2, $initialStats); // One overall, one system-specific.
        $this->assertEquals(1, $initialStats->whereNull('system_id')->first()->value);
        $this->assertEquals(1, $initialStats->where('system_id', $system->id)->first()->value);

        // Act
        $user->playerBadges()->delete(); // simulate resetting achievements by deleting the beaten game award

        // ... update stats again ...
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        $finalStats = PlayerStat::where('user_id', $user->id)->get();
        $this->assertCount(2, $finalStats); // they still exist, but we'll verify that they're zeroed out.

        $overallStats = $finalStats->whereNull('system_id')->first(); // overall stats
        $this->assertEquals(0, $overallStats->value); // !!
        $this->assertEquals(PlayerStatType::GamesBeatenHardcoreRetail, $overallStats->type);
        $this->assertNull($overallStats->last_game_id);
        $this->assertNull($overallStats->stat_updated_at);

        $systemStats = $finalStats->where('system_id', $system->id)->first(); // system-specific stats
        $this->assertEquals(0, $systemStats->value); // !!
        $this->assertEquals(PlayerStatType::GamesBeatenHardcoreRetail, $systemStats->type);
        $this->assertNull($systemStats->last_game_id);
        $this->assertNull($systemStats->stat_updated_at);
    }

    public function testItOnlyWritesAffectedRowsWhenANewAwardArrives(): void
    {
        // Arrange
        $user = User::factory()->create();
        $systems = System::factory()->count(2)->create();
        $gameOne = Game::factory()->create(['system_id' => $systems->get(0)->id, 'title' => 'Super Mario Bros.']);
        $gameTwo = Game::factory()->create(['system_id' => $systems->get(1)->id, 'title' => 'Sonic the Hedgehog']);

        $this->addGameBeatenAward($user, $gameOne, UnlockMode::Hardcore, Carbon::create(2023, 1, 1));

        Carbon::setTestNow(Carbon::create(2023, 6, 1));
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        $systemOneStat = PlayerStat::where('user_id', $user->id)->where('system_id', $systems->get(0)->id)->sole();
        $overallStat = PlayerStat::where('user_id', $user->id)->whereNull('system_id')->sole();

        // Act
        Event::fake();

        Carbon::setTestNow(Carbon::create(2023, 6, 2));
        $this->addGameBeatenAward($user, $gameTwo, UnlockMode::Hardcore, Carbon::create(2023, 2, 1));
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        Event::assertDispatchedTimes(PlayerBeatenGamesStatsUpdated::class, 1);

        // ... the untouched system's row was not rewritten ...
        $this->assertEquals(
            $systemOneStat->updated_at->toDateTimeString(),
            $systemOneStat->fresh()->updated_at->toDateTimeString()
        );

        // ... but the overall row was, in place ...
        $freshOverallStat = $overallStat->fresh();
        $this->assertEquals(2, $freshOverallStat->value);
        $this->assertEquals('2023-06-02 00:00:00', $freshOverallStat->updated_at->toDateTimeString());

        // ... and the new system got its own row ...
        $systemTwoStat = PlayerStat::where('user_id', $user->id)->where('system_id', $systems->get(1)->id)->sole();
        $this->assertEquals(1, $systemTwoStat->value);
        $this->assertEquals($gameTwo->id, $systemTwoStat->last_game_id);
    }

    public function testItDoesntDispatchAnEventWhenWipingUntrackedUserStats(): void
    {
        // Arrange
        $user = User::factory()->create();
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id, 'title' => 'Super Mario Bros.']);

        $this->addGameBeatenAward($user, $game, UnlockMode::Hardcore, Carbon::create(2023, 1, 1));
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        $user->unranked_at = now();
        $user->save();

        // Act
        Event::fake();
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        Event::assertNotDispatched(PlayerBeatenGamesStatsUpdated::class);
        $this->assertCount(0, PlayerStat::where('user_id', $user->id)->get());
    }

    public function testItHealsDuplicateOverallRowsForBeatenGamesStatTypes(): void
    {
        // Arrange
        $user = User::factory()->create();
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id, 'title' => 'Super Mario Bros.']);

        $this->addGameBeatenAward($user, $game, UnlockMode::Hardcore, Carbon::create(2023, 1, 1));
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        $originalOverallStat = PlayerStat::where('user_id', $user->id)->whereNull('system_id')->sole();

        PlayerStat::insert([
            'user_id' => $user->id,
            'system_id' => null,
            'type' => PlayerStatType::GamesBeatenHardcoreRetail,
            'last_game_id' => $game->id,
            'value' => 999,
            'stat_updated_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Act
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        $overallStats = PlayerStat::where('user_id', $user->id)->whereNull('system_id')->get();
        $this->assertCount(1, $overallStats);
        $this->assertEquals($originalOverallStat->id, $overallStats->first()->id);
        $this->assertEquals(1, $overallStats->first()->value);
    }

    public function testItLeavesDuplicateRowsOfOtherStatTypesAlone(): void
    {
        // Arrange
        $user = User::factory()->create();
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id, 'title' => 'Super Mario Bros.']);

        $this->addGameBeatenAward($user, $game, UnlockMode::Hardcore, Carbon::create(2023, 1, 1));
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        PlayerStat::insert([
            [
                'user_id' => $user->id,
                'system_id' => null,
                'type' => PlayerStatType::PointsHardcoreDay,
                'last_game_id' => null,
                'value' => 10,
                'stat_updated_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $user->id,
                'system_id' => null,
                'type' => PlayerStatType::PointsHardcoreDay,
                'last_game_id' => null,
                'value' => 20,
                'stat_updated_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Act
        (new UpdatePlayerBeatenGamesStatsAction())->execute($user);

        // Assert
        $pointsStats = PlayerStat::where('user_id', $user->id)
            ->where('type', PlayerStatType::PointsHardcoreDay)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $pointsStats);
        $this->assertEquals(10, $pointsStats->first()->value);
        $this->assertEquals(20, $pointsStats->last()->value);
    }

    protected function assertPlayerStatDetails(
        mixed $playerStats,
        int $gameId,
        ?int $systemId,
        Carbon $expectedDate,
        bool $isOverall = false,
    ): void {
        $query = $playerStats->where('last_game_id', $gameId);
        $query = $isOverall ? $query->whereNull('system_id') : $query->where('system_id', $systemId);

        $stat = $query->first();
        $this->assertNotNull($stat);
        $this->assertEquals($expectedDate->toDateTimeString(), $stat->stat_updated_at->toDateTimeString());
    }
}
