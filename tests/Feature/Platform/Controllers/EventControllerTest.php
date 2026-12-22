<?php

declare(strict_types=1);

namespace Tests\Feature\Platform\Controllers;

use App\Models\Event;
use App\Models\Game;
use App\Models\GameSet;
use App\Models\PlayerGame;
use App\Models\Role;
use App\Models\System;
use App\Models\User;
use App\Platform\Enums\GameSetType;
use Carbon\Carbon;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testShowReturnsCorrectPageForUnauthenticatedUsers(): void
    {
        // Arrange
        $system = System::factory()->create(['id' => System::Events]);
        $game = Game::factory()->create([
            'title' => 'Event 001',
            'system_id' => $system->id,
            'players_total' => 0,
            'achievements_published' => 0,
        ]);
        $event = Event::factory()->create([
            'legacy_game_id' => $game->id,
            'active_from' => '2020-01-01',
        ]);

        // Act
        $response = $this->get(route('event.show', $event));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('event.id')
            ->where('event.legacyGame.title', 'Event 001')
            ->missing('playerGame')
            ->missing('playerGameProgressionAwards')
            ->etc()
        );
    }

    public function testShowCountsEventMastersFromPlayerGames(): void
    {
        // Arrange
        $system = System::factory()->create(['id' => System::Events]);
        $game = Game::factory()->create([
            'title' => 'Event 001',
            'system_id' => $system->id,
            'achievements_published' => 3,
        ]);
        $event = Event::factory()->create([
            'legacy_game_id' => $game->id,
            'active_from' => '2020-01-01',
        ]);

        PlayerGame::factory()->create([
            'user_id' => User::factory()->create()->id,
            'game_id' => $game->id,
            'achievements_unlocked' => 3,
            'achievements_unlocked_hardcore' => 3,
        ]);

        // Act
        $response = $this->get(route('event.show', $event));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('numMasters', 1)
            ->etc()
        );
    }

    public function testShowIncludesUserSpecificDataForAuthenticatedUsers(): void
    {
        // Arrange
        $this->seed(RolesTableSeeder::class);

        $system = System::factory()->create(['id' => System::Events]);
        $game = Game::factory()->create([
            'title' => 'Event 001',
            'system_id' => $system->id,
            'players_total' => 0,
            'achievements_published' => 0,
        ]);
        $event = Event::factory()->create([
            'legacy_game_id' => $game->id,
            'active_from' => '2020-01-01',
        ]);

        $user = User::factory()->create(['preferences_bitfield' => 63, 'unread_messages' => 0]);
        $user->assignRole(Role::EVENT_MANAGER);
        $this->actingAs($user);

        // Act
        $response = $this->get(route('event.show', $event));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('playerGameProgressionAwards')
            ->where('can.manageEvents', true)
        );
    }

    public function testPreventsAccessForFutureEventsForNonEventManagers(): void
    {
        // Arrange
        $system = System::factory()->create(['id' => System::Events]);
        $game = Game::factory()->create([
            'title' => 'Event 001',
            'system_id' => $system->id,
            'players_total' => 0,
            'achievements_published' => 0,
        ]);
        $event = Event::factory()->create([
            'legacy_game_id' => $game->id,
            'active_from' => Carbon::now()->addMonth(),
        ]);

        $user = User::factory()->create(['preferences_bitfield' => 63, 'unread_messages' => 0]);
        $this->actingAs($user);

        // Act
        $response = $this->get(route('event.show', $event));

        // Assert
        $response->assertForbidden();
    }

    public function testAllowsAccessForFutureEventsForEventManagers(): void
    {
        // Arrange
        $this->seed(RolesTableSeeder::class);

        $system = System::factory()->create(['id' => System::Events]);
        $game = Game::factory()->create([
            'title' => 'Event 001',
            'system_id' => $system->id,
            'players_total' => 0,
            'achievements_published' => 0,
        ]);
        $event = Event::factory()->create([
            'legacy_game_id' => $game->id,
            'active_from' => Carbon::now()->addMonth(),
        ]);

        $user = User::factory()->create(['preferences_bitfield' => 63, 'unread_messages' => 0]);
        $user->assignRole(Role::EVENT_MANAGER);
        $this->actingAs($user);

        // Act
        $response = $this->get(route('event.show', $event));

        // Assert
        $response->assertOk();
    }

    public function testShowIncludesHubsAssociatedWithEventGame(): void
    {
        // Arrange
        $system = System::factory()->create(['id' => System::Events]);
        $game = Game::factory()->create([
            'title' => 'Event 001',
            'system_id' => $system->id,
            'players_total' => 0,
            'achievements_published' => 0,
        ]);
        $event = Event::factory()->create([
            'legacy_game_id' => $game->id,
            'active_from' => '2020-01-01',
        ]);

        $hub1 = GameSet::factory()->create(['type' => GameSetType::Hub, 'title' => 'Hub 1']);
        $hub2 = GameSet::factory()->create(['type' => GameSetType::Hub, 'title' => 'Hub 2']);
        $game->gameSets()->attach([$hub1->id, $hub2->id]);

        // Act
        $response = $this->get(route('event.show', $event));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('hubs', 2)
            ->where('hubs.0.title', 'Hub 1')
            ->where('hubs.1.title', 'Hub 2')
        );
    }
}
