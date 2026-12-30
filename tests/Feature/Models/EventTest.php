<?php

declare(strict_types=1);

use App\Models\Achievement;
use App\Models\Event;
use App\Models\EventAchievement;
use App\Models\Game;
use App\Models\System;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Platform\Concerns\TestsPlayerAchievements;

uses(RefreshDatabase::class);
uses(TestsPlayerAchievements::class);

class EventTestHelpers
{
    public static function createEvent(?Carbon $from = null, ?Carbon $until = null): Event
    {
        $developer = User::factory()->create();

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->count(6)->create([
            'game_id' => $game->id,
            'user_id' => $developer->id,
        ]);

        $eventSystem = System::factory()->create(['id' => System::Events, 'name' => 'Events']);
        $eventGame = Game::factory()->create(['system_id' => $system->id]);

        foreach ($game->achievements()->get() as $achievement) {
            $eventAchievement = Achievement::factory()->promoted()->create(['game_id' => $eventGame->id]);
            EventAchievement::factory()->create([
                'achievement_id' => $eventAchievement->id,
                'source_achievement_id' => $achievement->id,
                'active_from' => $from,
                'active_until' => $until,
            ]);
        }

        $raEvent = Event::factory()->create(['legacy_game_id' => $eventGame->id, 'active_from' => $from, 'active_until' => $until]);

        return $raEvent;
    }
}

it('when the event active ranges are set, achievement active ranges are updated', function () {
    // Arrange
    $raEvent = EventTestHelpers::createEvent();

    // Assert
    expect($raEvent->active_from)->toBeNull();
    expect($raEvent->active_until)->toBeNull();

    $raEvent->load('achievements');
    expect($raEvent->achievements->count())->toEqual(6);
    foreach ($raEvent->achievements as $achievement) {
        expect($achievement->active_from)->toBeNull();
        expect($achievement->active_until)->toBeNull();
    }

    // Act
    $from = Carbon::parse('2025-06-11');
    $until = Carbon::parse('2025-07-17');
    $raEvent->active_from = $from;
    $raEvent->active_until = $until;
    $raEvent->save();

    $raEvent->load('achievements'); // refresh related items
    expect($raEvent->achievements->count())->toEqual(6);
    foreach ($raEvent->achievements as $achievement) {
        expect($achievement->active_from)->toEqual($from);
        expect($achievement->active_until)->toEqual($until);
    }
});

it('when the event active ranges are updated, achievement active ranges are updated', function () {
    // Arrange
    $from = Carbon::parse('2025-06-11');
    $until = Carbon::parse('2025-07-17');
    $raEvent = EventTestHelpers::createEvent($from, $until);

    // Assert
    expect($raEvent->active_from)->toEqual($from);
    expect($raEvent->active_until)->toEqual($until);

    $raEvent->load('achievements');
    expect($raEvent->achievements->count())->toEqual(6);
    foreach ($raEvent->achievements as $achievement) {
        expect($achievement->active_from)->toEqual($from);
        expect($achievement->active_until)->toEqual($until);
    }

    // Arrange
    $from3 = $from->clone()->addDays(3);    // 06-14
    $achievement3 = $raEvent->achievements->get(2);
    $achievement3->active_from = $from3;
    $achievement3->active_until = null;
    $achievement3->save();

    $from5 = $from->clone()->subDays(3);     // 06-08
    $until5 = $until->clone()->subDays(3);   // 07-14
    $achievement5 = $raEvent->achievements->get(4);
    $achievement5->active_from = $from5;
    $achievement5->active_until = $until5;
    $achievement5->save();

    // Act
    $newFrom = $from->clone()->addDays(1);    // 06-12
    $newUntil = $until->clone()->subDays(1);  // 07-16
    $raEvent->active_from = $newFrom;
    $raEvent->active_until = $newUntil;
    $raEvent->save();

    $raEvent->load('achievements'); // refresh related items
    expect($raEvent->achievements->count())->toEqual(6);
    foreach ($raEvent->achievements as $achievement) {
        if ($achievement->id === $achievement3->id) {
            expect($achievement->active_from)->toEqual($from3);     // from3 after from, keep
            expect($achievement->active_until)->toEqual($newUntil); // until3 is null, replace
        } elseif ($achievement->id === $achievement5->id) {
            expect($achievement->active_from)->toEqual($newFrom);   // from5 before from, replace
            expect($achievement->active_until)->toEqual($until5);   // until5 before until, keep
        } else {
            expect($achievement->active_from)->toEqual($newFrom);   // from unchanged, replace
            expect($achievement->active_until)->toEqual($newUntil); // until unchanged, replace
        }
    }
});

it('when the event active ranges are updated, achievement eligibility is evaluated', function () {
    // Arrange
    $from = Carbon::parse('2025-06-11');
    $until = Carbon::parse('2025-07-17');
    $raEvent = EventTestHelpers::createEvent($from, $until);

    $player1 = User::factory()->create();
    $player2 = User::factory()->create();
    $achievement3 = $raEvent->achievements->get(2);
    $achievement3->load(['sourceAchievement', 'achievement']);

    // Unlock occurred after old until, but will be before new until
    $unlockDate = Carbon::parse('2025-07-17 14:10:11');
    $this->addHardcoreUnlock($player1, $achievement3->sourceAchievement, $unlockDate);
    $this->assertDoesNotHaveHardcoreUnlock($player1, $achievement3->achievement);

    // Unlock occurred after new until
    $unlockDate = Carbon::parse('2025-07-18 08:55:34');
    $this->addHardcoreUnlock($player2, $achievement3->sourceAchievement, $unlockDate);
    $this->assertDoesNotHaveHardcoreUnlock($player2, $achievement3->achievement);

    // Act
    $until = Carbon::parse('2025-07-18');
    $raEvent->active_until = $until;
    $raEvent->save();

    $this->assertHasHardcoreUnlock($player1, $achievement3->achievement);
    $this->assertDoesNotHaveHardcoreUnlock($player2, $achievement3->achievement);

    $raEvent->active_until = null;
    $raEvent->save();

    $this->assertHasHardcoreUnlock($player1, $achievement3->achievement);
    $this->assertHasHardcoreUnlock($player2, $achievement3->achievement);
});
