<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Achievement;
use App\Models\Game;
use App\Models\PlayerGame;
use App\Models\System;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Platform\Concerns\TestsPlayerAchievements;
use Tests\TestCase;

class UserGameRankAndScoreTest extends TestCase
{
    use RefreshDatabase;
    use BootstrapsApiV1;
    use TestsPlayerAchievements;

    public function testGetUserGameRankAndScoreUnknownUser(): void
    {
        $game = Game::factory()->create();

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => 'nonExistant', 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([]);
    }

    public function testGetUserGameRankAndScoreByName(): void
    {
        /** @var System $system */
        $system = System::factory()->create();
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => $system->id]);
        $publishedAchievements = Achievement::factory()->promoted()->count(3)->create(['game_id' => $game->id]);
        $firstAchievement = $publishedAchievements->get(0);
        $secondAchievement = $publishedAchievements->get(1);
        $thirdAchievement = $publishedAchievements->get(2);
        /** @var User $user */
        $user = User::factory()->create();
        $this->addHardcoreUnlock($user, $firstAchievement);
        $unlock2Time = Carbon::now();
        $this->addHardcoreUnlock($user, $secondAchievement, $unlock2Time);

        /** @var User $user2 */
        $user2 = User::factory()->create();
        $this->addHardcoreUnlock($user2, $firstAchievement);
        $this->addHardcoreUnlock($user2, $secondAchievement);
        $this->addHardcoreUnlock($user2, $thirdAchievement);

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $user->username, 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([[
                'User' => $user->username,
                'TotalScore' => $firstAchievement->points + $secondAchievement->points,
                'LastAward' => $unlock2Time->__toString(),
                'UserRank' => 2,
            ]]);
    }

    public function testGetUserGameRankAndScoreByUlid(): void
    {
        /** @var System $system */
        $system = System::factory()->create();
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => $system->id]);
        $publishedAchievements = Achievement::factory()->promoted()->count(3)->create(['game_id' => $game->id]);
        $firstAchievement = $publishedAchievements->get(0);
        $secondAchievement = $publishedAchievements->get(1);
        $thirdAchievement = $publishedAchievements->get(2);
        /** @var User $user */
        $user = User::factory()->create();
        $this->addHardcoreUnlock($user, $firstAchievement);
        $unlock2Time = Carbon::now();
        $this->addHardcoreUnlock($user, $secondAchievement, $unlock2Time);

        /** @var User $user2 */
        $user2 = User::factory()->create();
        $this->addHardcoreUnlock($user2, $firstAchievement);
        $this->addHardcoreUnlock($user2, $secondAchievement);
        $this->addHardcoreUnlock($user2, $thirdAchievement);

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $user->ulid, 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([[
                'User' => $user->username,
                'TotalScore' => $firstAchievement->points + $secondAchievement->points,
                'LastAward' => $unlock2Time->__toString(),
                'UserRank' => 2,
            ]]);
    }

    public function testGetUserGameRankAndScoreBreaksTiesByEarliestLastUnlockAndSkipsUntrackedPlayers(): void
    {
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $publishedAchievements = Achievement::factory()->promoted()->count(3)->create(['game_id' => $game->id, 'points' => 5]);
        $firstAchievement = $publishedAchievements->get(0);
        $secondAchievement = $publishedAchievements->get(1);

        /** @var User $user */
        $user = User::factory()->create();
        $this->addHardcoreUnlock($user, $firstAchievement, Carbon::now()->subHours(5));
        $this->addHardcoreUnlock($user, $secondAchievement, Carbon::now()->subHours(3));

        // ... same points, but reached them earlier: ranks ahead ...
        $earlierUser = User::factory()->create();
        $this->addHardcoreUnlock($earlierUser, $firstAchievement, Carbon::now()->subHours(5));
        $this->addHardcoreUnlock($earlierUser, $secondAchievement, Carbon::now()->subHours(4));

        // ... same points, but reached them later: ranks behind ...
        $laterUser = User::factory()->create();
        $this->addHardcoreUnlock($laterUser, $firstAchievement, Carbon::now()->subHours(5));
        $this->addHardcoreUnlock($laterUser, $secondAchievement, Carbon::now()->subHours(2));

        // ... more points: ranks ahead ...
        $topUser = User::factory()->create();
        foreach ($publishedAchievements as $achievement) {
            $this->addHardcoreUnlock($topUser, $achievement);
        }

        // ... more points, but untracked: not ranked ...
        $untrackedUser = User::factory()->create();
        $untrackedUser->update(['unranked_at' => now()]);
        foreach ($publishedAchievements as $achievement) {
            $this->addHardcoreUnlock($untrackedUser, $achievement);
        }

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $user->username, 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([[
                'User' => $user->username,
                'UserRank' => 3,
            ]]);
    }

    public function testGetUserGameRankAndScoreCountsPlayersAheadWithFewerButBiggerUnlocks(): void
    {
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $bigAchievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'points' => 25]);
        $smallAchievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'points' => 5]);
        $otherSmallAchievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'points' => 5]);

        // ... 10 points from 2 unlocks ...
        /** @var User $user */
        $user = User::factory()->create();
        $this->addHardcoreUnlock($user, $smallAchievement);
        $this->addHardcoreUnlock($user, $otherSmallAchievement);

        // ... 25 points from 1 unlock: ranks ahead despite fewer unlocks ...
        $bigUser = User::factory()->create();
        $this->addHardcoreUnlock($bigUser, $bigAchievement);

        // ... 5 points from 1 unlock: ranks behind ...
        $smallUser = User::factory()->create();
        $this->addHardcoreUnlock($smallUser, $smallAchievement);

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $user->username, 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([[
                'User' => $user->username,
                'TotalScore' => 10,
                'UserRank' => 2,
            ]]);
    }

    public function testGetUserGameRankAndScoreCountsTrackedPlayersWithMoreUnlocksThanTheTiedRange(): void
    {
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $achievements = Achievement::factory()->promoted()->count(4)->create(['game_id' => $game->id, 'points' => 5]);

        // ... 5 points from 1 unlock, any player with 2 or more unlocks has more points ...
        /** @var User $user */
        $user = User::factory()->create();
        $this->addHardcoreUnlock($user, $achievements->get(0), Carbon::now()->subHours(3));

        // ... same points, reached earlier: ranks ahead ...
        $earlierUser = User::factory()->create();
        $this->addHardcoreUnlock($earlierUser, $achievements->get(1), Carbon::now()->subHours(4));

        // ... more unlocks: ranks ahead ...
        $topUser = User::factory()->create();
        $this->addHardcoreUnlock($topUser, $achievements->get(0));
        $this->addHardcoreUnlock($topUser, $achievements->get(1));
        $this->addHardcoreUnlock($topUser, $achievements->get(2));

        // ... more unlocks, but untracked: not ranked ...
        $untrackedUser = User::factory()->create();
        $untrackedUser->update(['unranked_at' => now()]);
        foreach ($achievements as $achievement) {
            $this->addHardcoreUnlock($untrackedUser, $achievement);
        }

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $user->username, 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([[
                'User' => $user->username,
                'TotalScore' => 5,
                'UserRank' => 3,
            ]]);
    }

    public function testGetUserGameRankAndScoreGivesPlayersWithTheSameScoreAndLastAwardTheSameRank(): void
    {
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'points' => 5]);
        $unlockedAt = Carbon::now()->subHours(2);

        /** @var User $user */
        $user = User::factory()->create();
        $this->addHardcoreUnlock($user, $achievement, $unlockedAt);

        $twinUser = User::factory()->create();
        $this->addHardcoreUnlock($twinUser, $achievement, $unlockedAt);

        foreach ([$user, $twinUser] as $player) {
            $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $player->username, 'g' => $game->id]))
                ->assertSuccessful()
                ->assertJson([['User' => $player->username, 'UserRank' => 1]]);
        }
    }

    public function testGetUserGameRankAndScoreDoesNotRankZeroPointUnlocksAhead(): void
    {
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $zeroPointAchievements = Achievement::factory()->promoted()->count(2)->create(['game_id' => $game->id, 'points' => 0]);
        $fivePointAchievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'points' => 5]);

        // ... 5 points from 1 unlock ...
        /** @var User $user */
        $user = User::factory()->create();
        $this->addHardcoreUnlock($user, $fivePointAchievement);

        // ... more unlocks, but 0 points: ranks behind ...
        $zeroPointUser = User::factory()->create();
        foreach ($zeroPointAchievements as $achievement) {
            $this->addHardcoreUnlock($zeroPointUser, $achievement);
        }

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $user->username, 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([['User' => $user->username, 'TotalScore' => 5, 'UserRank' => 1]]);
    }

    public function testGetUserGameRankAndScoreUntracked(): void
    {
        /** @var System $system */
        $system = System::factory()->create();
        /** @var Game $game */
        $game = Game::factory()->create(['system_id' => $system->id]);
        $publishedAchievements = Achievement::factory()->promoted()->count(3)->create(['game_id' => $game->id]);
        $firstAchievement = $publishedAchievements->get(0);
        $secondAchievement = $publishedAchievements->get(1);
        $thirdAchievement = $publishedAchievements->get(2);
        /** @var User $user */
        $user = User::factory()->create(['unranked_at' => now()]);
        $this->addHardcoreUnlock($user, $firstAchievement);
        $unlock2Time = Carbon::now();
        $this->addHardcoreUnlock($user, $secondAchievement, $unlock2Time);

        /** @var User $user2 */
        $user2 = User::factory()->create();
        $this->addHardcoreUnlock($user2, $firstAchievement);
        $this->addHardcoreUnlock($user2, $secondAchievement);
        $this->addHardcoreUnlock($user2, $thirdAchievement);

        $this->get($this->apiUrl('GetUserGameRankAndScore', ['u' => $user->username, 'g' => $game->id]))
            ->assertSuccessful()
            ->assertJson([[
                'User' => $user->username,
                'TotalScore' => $firstAchievement->points + $secondAchievement->points,
                'LastAward' => $unlock2Time->__toString(),
                'UserRank' => null,
            ]]);
    }
}
