<?php

declare(strict_types=1);

use App\Models\Game;
use App\Models\GameRelease;
use App\Models\GameSet;
use App\Models\GameSetGame;
use App\Models\PlayerBadge;
use App\Models\User;
use App\Platform\Actions\SortGamesIntoHubsAction;
use App\Platform\Enums\GameReleaseRegion;
use App\Platform\Enums\ReleasedAtGranularity;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    // 1: Game A | 1990 | No series
    $this->gameA = Game::factory()->create(['title' => 'Game A', 'sort_title' => 'game a']);
    GameRelease::factory()->create(['game_id' => $this->gameA->id, 'released_at' => '1990-01-01', 'released_at_granularity' => ReleasedAtGranularity::Year->value]);

    // 2: Game B | Jan 1984 (JP), 20 Jun 1987 (US) | Series B
    $this->gameB = Game::factory()->create(['title' => 'Game B', 'sort_title' => 'game b 00001']);
    GameRelease::factory()->create(['game_id' => $this->gameB->id, 'released_at' => '1984-01-01', 'released_at_granularity' => ReleasedAtGranularity::Month->value, 'region' => GameReleaseRegion::Japan]);
    GameRelease::factory()->create(['game_id' => $this->gameB->id, 'released_at' => '1987-06-20', 'released_at_granularity' => ReleasedAtGranularity::Day->value, 'region' => GameReleaseRegion::NorthAmerica]);

    // 3: Game B 2 | 17 Oct 1990 | Series B
    $this->gameB2 = Game::factory()->create(['title' => 'Game B 2', 'sort_title' => 'game b 00002']);
    GameRelease::factory()->create(['game_id' => $this->gameB2->id, 'released_at' => '1990-10-17', 'released_at_granularity' => ReleasedAtGranularity::Day->value]);

    // 4: Game B 3 | 20 May 1993 | Series B
    $this->gameB3 = Game::factory()->create(['title' => 'Game B 3', 'sort_title' => 'game b 00003']);
    GameRelease::factory()->create(['game_id' => $this->gameB3->id, 'released_at' => '1993-05-20', 'released_at_granularity' => ReleasedAtGranularity::Day->value]);

    // 5: Game C | 12 Jan 1984 | Series C
    $this->gameC = Game::factory()->create(['title' => 'Game C', 'sort_title' => 'game c 00001']);
    GameRelease::factory()->create(['game_id' => $this->gameC->id, 'released_at' => '1984-01-12', 'released_at_granularity' => ReleasedAtGranularity::Day->value]);

    // 6: C Spinoff | 16 Mar 1987 | Series C
    $this->gameCSpinoff = Game::factory()->create(['title' => 'C Spinoff', 'sort_title' => 'c spinoff']);
    GameRelease::factory()->create(['game_id' => $this->gameCSpinoff->id, 'released_at' => '1987-03-16', 'released_at_granularity' => ReleasedAtGranularity::Day->value]);

    // 7: Game C 2 | 21 Dec 1989 | Series C
    $this->gameC2 = Game::factory()->create(['title' => 'Game C 2', 'sort_title' => 'game c 00002']);
    GameRelease::factory()->create(['game_id' => $this->gameC2->id, 'released_at' => '1989-12-21', 'released_at_granularity' => ReleasedAtGranularity::Day->value]);

    // 8: D: The Game | 03 Aug 1986 | No series
    $this->gameD = Game::factory()->create(['title' => 'D: The Game', 'sort_title' => 'd game']);
    GameRelease::factory()->create(['game_id' => $this->gameD->id, 'released_at' => '1986-08-03', 'released_at_granularity' => ReleasedAtGranularity::Day->value]);

    $this->seriesB = GameSet::factory()->create(['title' => '[Series - B]', 'sort_title' => 'series - b']);
    GameSetGame::factory()->create(['game_set_id' => $this->seriesB, 'game_id' => $this->gameB]);
    GameSetGame::factory()->create(['game_set_id' => $this->seriesB, 'game_id' => $this->gameB2]);
    GameSetGame::factory()->create(['game_set_id' => $this->seriesB, 'game_id' => $this->gameB3]);

    $this->seriesC = GameSet::factory()->create(['title' => '[Series - C]', 'sort_title' => 'series - b']);
    GameSetGame::factory()->create(['game_set_id' => $this->seriesC, 'game_id' => $this->gameC]);
    GameSetGame::factory()->create(['game_set_id' => $this->seriesC, 'game_id' => $this->gameCSpinoff]);
    GameSetGame::factory()->create(['game_set_id' => $this->seriesC, 'game_id' => $this->gameC2]);

    $this->seriesCAlt = GameSet::factory()->create(['title' => '[Subseries - Alt C]', 'sort_title' => 'subseries - alt c']);
    GameSetGame::factory()->create(['game_set_id' => $this->seriesCAlt, 'game_id' => $this->gameCSpinoff]);
});

test('given no sort specified, sorts by sort_title', function () {
    // ARRANGE

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameB2->id,
        $this->gameCSpinoff->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameC2->id,
    ], [], []);

    // ASSERT
    $this->assertEquals([
        $this->gameCSpinoff->id, // c spinoff
        $this->gameD->id,        // d game
        $this->gameA->id,        // game a
        $this->gameB2->id,       // game b 00002
        $this->gameC2->id,       // game c 00002
    ], $sorted);
});

test('given sort is title, sorts by sort_title', function () {
    // ARRANGE

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameB2->id,
        $this->gameCSpinoff->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameC2->id,
    ], [], ['title']);

    // ASSERT
    $this->assertEquals([
        $this->gameCSpinoff->id, // c spinoff
        $this->gameD->id,        // d game
        $this->gameA->id,        // game a
        $this->gameB2->id,       // game b 00002
        $this->gameC2->id,       // game c 00002
    ], $sorted);
});

test('given sort is -title, sorts by sort_title reverse', function () {
    // ARRANGE

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameB2->id,
        $this->gameCSpinoff->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameC2->id,
    ], [], ['-title']);

    // ASSERT
    $this->assertEquals([
        $this->gameC2->id,       // game c 00002
        $this->gameB2->id,       // game b 00002
        $this->gameA->id,        // game a
        $this->gameD->id,        // d game
        $this->gameCSpinoff->id, // c spinoff
    ], $sorted);
});

test('given sort is releasedAt, sorts by release date', function () {
    // ARRANGE

    // Game E | (no release info) | No series
    $gameE = Game::factory()->create(['title' => 'Game E', 'sort_title' => 'game e']);

    // Game F | (release info with no date) | No series
    $gameF = Game::factory()->create(['title' => 'Game F', 'sort_title' => 'game f']);
    GameRelease::factory()->create(['game_id' => $gameF->id, 'released_at' => null, 'released_at_granularity' => null]);

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameB2->id,
        $this->gameB->id,
        $gameF->id,
        $this->gameA->id,
        $this->gameC2->id,
        $this->gameC->id,
        $gameE->id,
        $this->gameB3->id,
    ], [], ['releasedAt']);

    // ASSERT
    $this->assertEquals([
        $this->gameC->id,  // 1984-01-12
        $this->gameB->id,  // 1984-01 (month sorts after day granularity); oldest release date used
        $this->gameC2->id, // 1989-12-21
        $this->gameB2->id, // 1990-10-17
        $this->gameA->id,  // 1990 (year only sorts after month/day granularities)
        $this->gameB3->id, // 1993-05-20
        $gameE->id,        // (no release date sorted after everything else - subsort by sort_title)
        $gameF->id,        // (no release date sorted after everything else - subsort by sort_title)
    ], $sorted);
});

test('given sort is -releasedAt, sorts by release date reversed', function () {
    // ARRANGE

    // Game E | (no release info) | No series
    $gameE = Game::factory()->create(['title' => 'Game E', 'sort_title' => 'game e']);

    // Game F | (release info with no date) | No series
    $gameF = Game::factory()->create(['title' => 'Game F', 'sort_title' => 'game f']);
    GameRelease::factory()->create(['game_id' => $gameF->id, 'released_at' => null, 'released_at_granularity' => null]);

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameB2->id,
        $this->gameB->id,
        $gameF->id,
        $this->gameA->id,
        $this->gameC2->id,
        $this->gameC->id,
        $gameE->id,
        $this->gameB3->id,
    ], [], ['-releasedAt']);

    // ASSERT
    $this->assertEquals([
        $this->gameB3->id, // 1993-05-20
        $this->gameB2->id, // 1990-10-17
        $this->gameA->id,  // 1990 (year only sorts after month/day granularities)
        $this->gameC2->id, // 1989-12-21
        $this->gameC->id,  // 1984-01-12
        $this->gameB->id,  // 1984-01 (month sorts after day granularity); oldest release date used
        $gameE->id,        // (no release date sorted after everything else - subsort by sort_title)
        $gameF->id,        // (no release date sorted after everything else - subsort by sort_title)
    ], $sorted);
});

test('given sort is earnedAt, sorts by earned date', function () {
    // ARRANGE
    $player = User::factory()->create();
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-03 09:12:01', 'award_key' => $this->gameC->id, 'award_tier' => 0, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-04 10:10:43', 'award_key' => $this->gameC2->id, 'award_tier' => 0, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-05 12:49:17', 'award_key' => $this->gameB->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-05 17:51:55', 'award_key' => $this->gameD->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-06 14:02:36', 'award_key' => $this->gameA->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-07 11:39:22', 'award_key' => $this->gameC->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-08 16:44:51', 'award_key' => $this->gameB2->id, 'award_tier' => 1, 'user_id' => $player->id]);

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameA->id,
        $this->gameB->id,
        $this->gameB2->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameC2->id,
        $this->gameD->id,
    ], [], ['earnedAt'], $player);

    // ASSERT
    $this->assertEquals([
        $this->gameC2->id, // 04 10 (only has casual badge)
        $this->gameB->id,  // 05 12
        $this->gameD->id,  // 05 17
        $this->gameA->id,  // 06 14
        $this->gameC->id,  // 07 11 (only hardcore badge is tracked)
        $this->gameB2->id, // 08 16
        $this->gameB3->id, // unearned listed last
    ], $sorted);
});

test('given sort is -earnedAt, sorts by earned date reversed', function () {
    // ARRANGE
    $player = User::factory()->create();
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-03 09:12:01', 'award_key' => $this->gameC->id, 'award_tier' => 0, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-04 10:10:43', 'award_key' => $this->gameC2->id, 'award_tier' => 0, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-05 12:49:17', 'award_key' => $this->gameB->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-05 17:51:55', 'award_key' => $this->gameD->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-06 14:02:36', 'award_key' => $this->gameA->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-07 11:39:22', 'award_key' => $this->gameC->id, 'award_tier' => 1, 'user_id' => $player->id]);
    PlayerBadge::factory()->create(['awarded_at' => '2000-03-08 16:44:51', 'award_key' => $this->gameB2->id, 'award_tier' => 1, 'user_id' => $player->id]);

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameA->id,
        $this->gameB->id,
        $this->gameB2->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameC2->id,
        $this->gameD->id,
    ], [], ['-earnedAt'], $player);

    // ASSERT
    $this->assertEquals([
        $this->gameB2->id, // 08 16
        $this->gameC->id,  // 07 11 (only hardcore badge is tracked)
        $this->gameA->id,  // 06 14
        $this->gameD->id,  // 05 17
        $this->gameB->id,  // 05 12
        $this->gameC2->id, // 04 10 (only has casual badge)
        $this->gameB3->id, // unearned listed last
    ], $sorted);
});

test('given sort is series, sorts by series, then sort_title', function () {
    // ARRANGE

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameC2->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameCSpinoff->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameB->id,
        $this->gameB2->id,
    ], [], ['series']);

    // ASSERT
    $this->assertEquals([
        $this->gameB->id,        // series b first
        $this->gameB2->id,
        $this->gameB3->id,
        $this->gameCSpinoff->id, // then series c ("C Spinoff" comes before "Game C")
        $this->gameC->id,
        $this->gameC2->id,
        $this->gameD->id,        // then things without a series
        $this->gameA->id,        // "D: The Game" comes before "Game A"
    ], $sorted);
});

test('given sort is series+releasedAt, sorts by series, then release date', function () {
    // ARRANGE

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameC2->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameCSpinoff->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameB->id,
        $this->gameB2->id,
    ], [], ['series', 'releasedAt']);

    // ASSERT
    $this->assertEquals([
        $this->gameB->id,        // series b first
        $this->gameB2->id,
        $this->gameB3->id,
        $this->gameC->id,        // then series c ("C Spinoff" released between "Game C" and "Game C2")
        $this->gameCSpinoff->id,
        $this->gameC2->id,
        $this->gameD->id,        // then things without a series
        $this->gameA->id,        // "D: The Game" released before "Game A"
    ], $sorted);
});

test('given explicit hubs, sorts by hub, then sort_title', function () {
    // ARRANGE

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameC2->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameCSpinoff->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameB->id,
        $this->gameB2->id,
    ], [$this->seriesCAlt->id, $this->seriesB->id], []);

    // ASSERT
    $this->assertEquals([
        $this->gameCSpinoff->id, // series c alt first
        $this->gameB->id,        // series b alphabetically
        $this->gameB2->id,
        $this->gameB3->id,
        $this->gameD->id,        // then everything else alphabetically
        $this->gameA->id,
        $this->gameC->id,
        $this->gameC2->id,
    ], $sorted);
});

test('given explicit hub and no series sort, does not pull all elements of series into the hub group', function () {
    // ARRANGE
    $genre = GameSet::factory()->create(['title' => '[Genre - Action]', 'sort_title' => 'genre - action']);
    GameSetGame::factory()->create(['game_set_id' => $genre, 'game_id' => $this->gameB2->id]);
    GameSetGame::factory()->create(['game_set_id' => $genre, 'game_id' => $this->gameD->id]);
    GameSetGame::factory()->create(['game_set_id' => $genre, 'game_id' => $this->gameCSpinoff->id]);

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameC2->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameCSpinoff->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameB->id,
        $this->gameB2->id,
    ], [$genre->id, $this->seriesCAlt->id], []);

    // ASSERT
    $this->assertEquals([
        $this->gameCSpinoff->id, // genre gets "C Spinoff", "D: The Game" and "Game B 2"
        $this->gameD->id,        // seriesCAlt gets nothing as it's already been grabbed by genre
        $this->gameB2->id,
        $this->gameA->id,        // remaining titles alphabetically
        $this->gameB->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameC2->id,
    ], $sorted);
});

test('given explicit hub and series sort, pulls all elements of series into the hub group', function () {
    // ARRANGE
    $genre = GameSet::factory()->create(['title' => '[Genre - Action]', 'sort_title' => 'genre - action']);
    GameSetGame::factory()->create(['game_set_id' => $genre, 'game_id' => $this->gameB2->id]);
    GameSetGame::factory()->create(['game_set_id' => $genre, 'game_id' => $this->gameD->id]);
    GameSetGame::factory()->create(['game_set_id' => $genre, 'game_id' => $this->gameCSpinoff->id]);

    // ACT
    $sorted = (new SortGamesIntoHubsAction())->execute([
        $this->gameC2->id,
        $this->gameA->id,
        $this->gameD->id,
        $this->gameCSpinoff->id,
        $this->gameB3->id,
        $this->gameC->id,
        $this->gameB->id,
        $this->gameB2->id,
    ], [$genre->id, $this->seriesCAlt->id], ['series']);

    // ASSERT
    $this->assertEquals([
        $this->gameB->id,        // genre gets games D an B, which pulls in all of series B and series gets sorted first
        $this->gameB2->id,       // it doesn't get game C spinoff, as that's explicitly pulled in by a requested series
        $this->gameB3->id,
        $this->gameD->id,        // "D: The Game" is alphabetically before "Game B", but series are prioritized within the genre
        $this->gameCSpinoff->id, // the requested c alt series
        $this->gameC->id,        // remaining titles belonging to a series are grouped first (series C)
        $this->gameC2->id,
        $this->gameA->id,        // remaining titles alphabetically
    ], $sorted);
});
