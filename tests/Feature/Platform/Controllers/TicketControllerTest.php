<?php

declare(strict_types=1);

namespace Tests\Feature\Platform\Controllers;

use App\Community\Enums\TicketState;
use App\Models\Achievement;
use App\Models\Emulator;
use App\Models\Game;
use App\Models\GameHash;
use App\Models\PlayerAchievement;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\System;
use App\Models\Ticket;
use App\Models\User;
use App\Platform\Actions\AssociateAchievementSetToGameAction;
use App\Platform\Actions\UpsertGameCoreAchievementSetFromLegacyFlagsAction;
use App\Platform\Enums\AchievementSetType;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TicketControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testCreateDoesNotAllowUnverifiedUsers(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => null, // !!
        ]);
        $this->actingAs($user);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertStatus(403);
    }

    public function testCreateDoesNotAllowMutedUsers(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'muted_until' => Carbon::parse('2035-01-01'), // !!
        ]);
        $this->actingAs($user);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertStatus(403);
    }

    public function testCreateDoesNotAllowNewUsers(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now(), // !!
        ]);
        $this->actingAs($user);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertStatus(403);
    }

    public function testCreateDoesNotAllowUsersWhoHaveNeverPlayedTheGame(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'created_at' => Carbon::now()->subWeeks(2),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        // !! there is no PlayerGame associated with this user and game

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertStatus(403);
    }

    public function testCreateRedirectsIfTheUserAlreadyHasAnOpenedTicket(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // !! they have an existing ticket !!
        $existingTicket = Ticket::factory()->create([
            'reporter_id' => $user->id,
            'ticketable_id' => $achievement->id,
            'state' => TicketState::Open, // !!
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertRedirect(route('ticket.show', ['ticket' => $existingTicket->id]));
    }

    public function testCreateGivenThereAreNoHashesItRedirects(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $emulators = Emulator::factory()->count(3)->create();
        $system->emulators()->attach($emulators->pluck('id'));

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertRedirect(route('achievement.report-issue', $achievement->id));
    }

    public function testCreateGivenThereAreNoEmulatorsItRedirects(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $gameHashes = GameHash::factory()->count(5)->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertRedirect(route('achievement.report-issue', $achievement->id));
    }

    public function testCreateGivenAStandaloneGameWithNoHashesOrEmulatorsItRendersTheForm(): void
    {
        // Arrange
        $system = System::factory()->create(['id' => System::Standalones, 'name' => 'Standalone', 'active' => true]);
        $game = Game::factory()->create(['title' => 'Cattopia', 'system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('achievement/[achievement]/tickets/create')
            ->has('emulators', 0)
            ->has('gameHashes', 0)
        );
    }

    public function testCreateGivenUserHasNoPlayerSessionReturnsCorrectProps(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $gameHashes = GameHash::factory()->count(5)->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $emulators = Emulator::factory()->count(3)->create();
        $system->emulators()->attach($emulators->pluck('id'));

        Emulator::factory()->count(2)->create(); // verify not all emulators are put in props

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->where('achievement.id', $achievement->id)
            ->where('achievement.title', $achievement->title)

            ->where('achievement.game.id', $game->id)
            ->where('achievement.game.title', $game->title)

            ->where('achievement.game.system.id', $system->id)
            ->where('achievement.game.system.name', $system->name)

            ->has('emulators', 3)

            ->has('gameHashes', 5)
        );
    }

    public function testCreateGivenAttachmentsAreEnabledReturnsPermissionAndUploadRules(): void
    {
        // Arrange
        config(['feature.ticket_attachments' => true]);

        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        GameHash::factory()->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $system->emulators()->attach(Emulator::factory()->create()->id);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->where('can.createTicketAttachments', true)
            ->where('attachmentRules.maxFiles', (int) config('attachments.max_files_per_attachable'))
            ->where('attachmentRules.batterySaveFileNamePatterns', fn ($patterns) => collect($patterns)->contains('\.sav$'))
            ->where('savSaveStateAttachmentRules.batterySaveFileNamePatterns', fn ($patterns) => !collect($patterns)->contains('\.sav$'))
            ->where('savSaveStateEmulatorIds', Emulator::SavSaveStateEmulatorIds)
            ->where('rapFileEmulatorIds', Emulator::RapFileEmulatorIds)
        );
    }

    public function testCreateGivenAttachmentsAreDisabledDoesNotAllowAttachments(): void
    {
        // Arrange
        config(['feature.ticket_attachments' => false]);

        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        GameHash::factory()->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $system->emulators()->attach(Emulator::factory()->create()->id);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->where('can.createTicketAttachments', false)
        );
    }

    public function testCreateGivenUserHasPlayerSessionReturnsCorrectProps(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $gameHashes = GameHash::factory()->count(5)->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $emulatorOne = Emulator::factory()->create(['name' => 'RALibRetro']);
        $emulatorTwo = Emulator::factory()->create(['name' => 'RetroArch']);
        $emulatorThree = Emulator::factory()->create(['name' => 'RAP64']);
        $system->emulators()->attach($emulatorOne->id);
        $system->emulators()->attach($emulatorTwo->id);
        $system->emulators()->attach($emulatorThree->id);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);
        $playerSession = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_hash_id' => $gameHashes->get(2)->id,
            'game_id' => $game->id,
            'hardcore' => true,
            'user_agent' => 'RetroArch/1.19.1 (Windows 8 x64 Build 9200 6.2) mupen64plus_next_libretro/2.6-Vulkan_5d2ac21',
            'duration' => 10,
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $user->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => now(),
            'unlocked_hardcore_at' => now(),
            'player_session_id' => $playerSession->id,
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->where('achievement.id', $achievement->id)
            ->where('achievement.title', $achievement->title)

            ->where('achievement.game.id', $game->id)
            ->where('achievement.game.title', $game->title)

            ->where('achievement.game.system.id', $system->id)
            ->where('achievement.game.system.name', $system->name)

            ->has('emulators', 3)

            ->has('gameHashes', 5)

            ->has('sessions', 1)
            ->where('sessions.0.id', $playerSession->id)
            ->where('sessions.0.isUnlockSession', true)
            ->where('sessions.0.emulator', 'RetroArch')
            ->where('sessions.0.emulatorVersion', '1.19.1')
            ->where('sessions.0.emulatorCore', 'mupen64plus_next')
            ->where('sessions.0.gameHashId', $gameHashes->get(2)->id)
            ->where('sessions.0.isHardcore', true)
            ->where('selectedMode', 1)
        );
    }

    public function testCreateGivenRecentHardcoreSessionButNoUnlockSetsHardcoreMode(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $gameHashes = GameHash::factory()->count(5)->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $emulatorOne = Emulator::factory()->create(['name' => 'RALibRetro']);
        $system->emulators()->attach($emulatorOne->id);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);
        PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_hash_id' => $gameHashes->get(2)->id,
            'game_id' => $game->id,
            'hardcore' => true,
            'user_agent' => 'RetroArch/1.19.1 (Windows 8 x64 Build 9200 6.2) mupen64plus_next_libretro/2.6-Vulkan_5d2ac21',
            'duration' => 10,
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->where('selectedMode', 1)
        );
    }

    public function testCreateGivenShortSessionDoesNotUseItForEmulatorInfo(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $gameHashes = GameHash::factory()->count(5)->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $emulatorOne = Emulator::factory()->create(['name' => 'RALibRetro']);
        $system->emulators()->attach($emulatorOne->id);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);
        PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_hash_id' => $gameHashes->get(2)->id,
            'game_id' => $game->id,
            'hardcore' => true,
            'user_agent' => 'RetroArch/1.19.1 (Windows 8 x64 Build 9200 6.2) mupen64plus_next_libretro/2.6-Vulkan_5d2ac21',
            'duration' => 4, // !!!! less than 5 minutes
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->has('sessions', 0)
        );
    }

    public function testCreatePrefersUnlockSessionOverMoreRecentSession(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        $gameHashes = GameHash::factory()->count(5)->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $emulatorOne = Emulator::factory()->create(['name' => 'RALibRetro']);
        $system->emulators()->attach($emulatorOne->id);

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 63,
            'unread_messages' => 0,
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // we'll have an old session with an achievement unlock
        $oldSession = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'user_agent' => 'RetroArch/1.18.0',
            'created_at' => now()->subDays(2),
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $user->id,
            'achievement_id' => $achievement->id,
            'player_session_id' => $oldSession->id,
        ]);

        // we'll also have a new session that has no unlocks
        PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 10,
            'user_agent' => 'RetroArch/1.19.0',
            'created_at' => now()->subDay(),
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->where('sessions.1.id', $oldSession->id) // this is the older session where there was an unlock
            ->where('sessions.1.isUnlockSession', true)
            ->where('sessions.1.emulatorVersion', '1.18.0')
            ->has('sessions', 2)
        );
    }

    public function testCreateListsEachSetupOnceWithWhenItWasLastPlayed(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
        GameHash::factory()->create(['game_id' => $game->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $emulator = Emulator::factory()->create(['name' => 'RetroArch']);
        $system->emulators()->attach($emulator->id);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        // ... the unlock happened in a short session a month ago, on an older emulator version ...
        $unlockSession = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 2,
            'user_agent' => 'RetroArch/1.18.0',
            'created_at' => now()->subMonth(),
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $user->id,
            'achievement_id' => $achievement->id,
            'player_session_id' => $unlockSession->id,
        ]);

        // ... the player has played three more times since then with one newer setup ...
        $recentSessions = collect(range(1, 3))->map(fn (int $daysAgo) => PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $game->id,
            'duration' => 30,
            'user_agent' => 'RetroArch/1.19.1',
            'hardcore' => true,
            'created_at' => now()->subDays($daysAgo),
        ]));

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $achievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->has('sessions', 2)
            ->where('sessions.0.id', $recentSessions[0]->id)
            ->where('sessions.0.lastPlayedAt', $recentSessions[0]->created_at->addMinutes(30)->toIso8601String())
            ->where('sessions.0.emulatorVersion', '1.19.1')
            ->where('sessions.0.isUnlockSession', false)
            ->where('sessions.1.id', $unlockSession->id)
            ->where('sessions.1.emulatorVersion', '1.18.0')
            ->where('sessions.1.isUnlockSession', true)
        );
    }

    public function testCreateIncludesBaseGameHashForBonusAchievement(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $emulator = Emulator::factory()->create(['active' => true]);
        $system->emulators()->attach($emulator->id);

        // ... create base game with a core set and bonus game with a bonus set ...
        $baseGame = Game::factory()->create(['system_id' => $system->id]);
        $bonusGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $bonusAchievement = Achievement::factory()->promoted()->create(['game_id' => $bonusGame->id]);

        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($bonusGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $bonusGame, AchievementSetType::Bonus, 'Bonus');

        $baseHash = GameHash::factory()->create(['game_id' => $baseGame->id]);
        $bonusHash = GameHash::factory()->create(['game_id' => $bonusGame->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $baseGame->id]);
        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $bonusGame->id]);

        // ... user played using the base game hash (which also loads the bonus set) ...
        PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $baseGame->id,
            'game_hash_id' => $baseHash->id,
            'duration' => 60,
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $bonusAchievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->has('gameHashes', 2) // !!
            ->where('gameHashes.0.id', $baseHash->id)
            ->where('gameHashes.1.id', $bonusHash->id)
        );
    }

    public function testCreateAutoSelectsBaseGameHashForBonusAchievement(): void
    {
        // Arrange
        $system = System::factory()->create(['active' => true]);
        $emulator = Emulator::factory()->create(['name' => 'RetroArch', 'active' => true]);
        $system->emulators()->attach($emulator->id);

        $baseGame = Game::factory()->create(['system_id' => $system->id]);
        $bonusGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $bonusAchievement = Achievement::factory()->promoted()->create(['game_id' => $bonusGame->id]);

        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($bonusGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $bonusGame, AchievementSetType::Bonus, 'Bonus');

        $baseHash = GameHash::factory()->create(['game_id' => $baseGame->id]);
        GameHash::factory()->create(['game_id' => $bonusGame->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        // ... user only has a session with the base game hash ...
        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $baseGame->id]);
        $baseSession = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $baseGame->id,
            'game_hash_id' => $baseHash->id,
            'duration' => 60,
            'hardcore' => true,
            'user_agent' => 'RetroArch/1.19.1 (Windows) mupen64plus_next',
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $bonusAchievement]));

        // Assert
        // ... base game hash should be auto-selected with emulator info populated ...
        $response->assertInertia(fn (Assert $page) => $page
            ->where('sessions.0.id', $baseSession->id)
            ->where('sessions.0.gameHashId', $baseHash->id)
            ->where('sessions.0.emulator', 'RetroArch')
            ->where('sessions.0.emulatorVersion', '1.19.1')
            ->where('selectedMode', 1)
        );
    }

    public function testCreateExcludesBaseGameHashForSpecialtyAchievement(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $emulator = Emulator::factory()->create(['active' => true]);
        $system->emulators()->attach($emulator->id);

        // ... create base game with a core set and a specialty game with a specialty set ...
        $baseGame = Game::factory()->create(['system_id' => $system->id]);
        $specialtyGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $specialtyAchievement = Achievement::factory()->promoted()->create(['game_id' => $specialtyGame->id]);

        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($specialtyGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $specialtyGame, AchievementSetType::Specialty, 'Specialty');

        $baseHash = GameHash::factory()->create(['game_id' => $baseGame->id]);
        $specialtyHash = GameHash::factory()->create(['game_id' => $specialtyGame->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $baseGame->id]);
        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $specialtyGame->id]);

        // ... user played using the base game hash ...
        PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $baseGame->id,
            'game_hash_id' => $baseHash->id,
            'duration' => 60,
        ]);

        // Act
        // ... user wants to open a ticket for something on the specialty set ...
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $specialtyAchievement]));

        // Assert
        // ... should not include any base game hash ...
        $response->assertInertia(fn (Assert $page) => $page
            ->has('gameHashes', 1) // !!
            ->where('gameHashes.0.id', $specialtyHash->id)
        );
    }

    public function testCreateListsOnlySpecialtyGameSessionsForSpecialtyAchievement(): void
    {
        // Arrange
        $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
        $emulator = Emulator::factory()->create(['active' => true]);
        $system->emulators()->attach($emulator->id);

        $baseGame = Game::factory()->create(['system_id' => $system->id]);
        $specialtyGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $specialtyAchievement = Achievement::factory()->promoted()->create(['game_id' => $specialtyGame->id]);

        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($specialtyGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $specialtyGame, AchievementSetType::Specialty, 'Specialty');

        $baseHash = GameHash::factory()->create(['game_id' => $baseGame->id]);
        $specialtyHash = GameHash::factory()->create(['game_id' => $specialtyGame->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $baseGame->id]);
        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $specialtyGame->id]);

        $specialtySession = PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $specialtyGame->id,
            'game_hash_id' => $specialtyHash->id,
            'duration' => 60,
            'created_at' => now()->subDays(3),
        ]);

        PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $baseGame->id,
            'game_hash_id' => $baseHash->id,
            'duration' => 60,
            'created_at' => now()->subDay(),
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $specialtyAchievement]));

        // Assert
        $response->assertInertia(fn (Assert $page) => $page
            ->has('sessions', 1)
            ->where('sessions.0.id', $specialtySession->id)
            ->where('sessions.0.gameHashId', $specialtyHash->id)
        );
    }

    public function testCreateAllowsUserWithOnlyBaseGamePlayerGameForBonusAchievement(): void
    {
        // Arrange
        $system = System::factory()->create(['active' => true]);
        $emulator = Emulator::factory()->create(['active' => true]);
        $system->emulators()->attach($emulator->id);

        $baseGame = Game::factory()->create(['system_id' => $system->id]);
        $bonusGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $bonusAchievement = Achievement::factory()->promoted()->create(['game_id' => $bonusGame->id]);

        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($bonusGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $bonusGame, AchievementSetType::Bonus, 'Bonus');

        GameHash::factory()->create(['game_id' => $bonusGame->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        PlayerGame::factory()->create([
            'user_id' => $user->id,
            'game_id' => $baseGame->id, // !!
        ]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $bonusAchievement]));

        // Assert
        $response->assertOk();
    }

    public function testCreateDoesNotAllowUserWithOnlyBaseGamePlayerGameForSpecialtyAchievement(): void
    {
        // Arrange
        $system = System::factory()->create(['active' => true]);
        $emulator = Emulator::factory()->create(['active' => true]);
        $system->emulators()->attach($emulator->id);

        $baseGame = Game::factory()->create(['system_id' => $system->id]);
        $specialtyGame = Game::factory()->create(['system_id' => $system->id]);
        Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $specialtyAchievement = Achievement::factory()->promoted()->create(['game_id' => $specialtyGame->id]);

        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($specialtyGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $specialtyGame, AchievementSetType::Specialty, 'Specialty');

        GameHash::factory()->create(['game_id' => $specialtyGame->id]);

        /** @var User $user */
        $user = User::factory()->create([
            'created_at' => Carbon::now()->subWeeks(2),
            'email_verified_at' => Carbon::parse('2013-01-01'),
            'unread_messages' => 0,
        ]);
        $this->actingAs($user);

        // ... specialty sets are isolated, so the base game alone should not grant access ...
        PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $baseGame->id]);

        // Act
        $response = $this->get(route('achievement.tickets.create', ['achievement' => $specialtyAchievement]));

        // Assert
        $response->assertStatus(403);
    }
}
