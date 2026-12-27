<?php

declare(strict_types=1);

use App\Community\Enums\CommentableType;
use App\Community\Enums\SubscriptionSubjectType;
use App\Community\Enums\TicketAction;
use App\Community\Enums\TicketResolution;
use App\Community\Enums\TicketState;
use App\Community\Enums\TicketType;
use App\Community\Services\SubscriptionService;
use App\Enums\ClientSupportLevel;
use App\Enums\UserPreference;
use App\Models\Achievement;
use App\Models\Comment;
use App\Models\Emulator;
use App\Models\EmulatorCoreRestriction;
use App\Models\EmulatorUserAgent;
use App\Models\Game;
use App\Models\GameHash;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\Role;
use App\Models\System;
use App\Models\Ticket;
use App\Models\Trigger;
use App\Models\User;
use App\Notifications\Ticket\TicketClaimChangedNotification;
use App\Notifications\Ticket\TicketStatusUpdatedNotification;
use App\Platform\Enums\TriggerableType;
use Carbon\Carbon;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('given the reporter is muted, it prevents ticket creation', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
        'muted_until' => Carbon::parse('2035-01-01'), // !!
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.16.0',
        'core' => 'mupen64plus',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertForbidden();
});

it('given the reporter account is too new, it prevents ticket creation', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now(), // !!
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.16.0',
        'core' => 'mupen64plus',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertForbidden();
});

it('given a valid submission, it creates the ticket', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);
    $emulator = Emulator::factory()->create(['name' => 'RetroArch']);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.16.0',
        'core' => 'mupen64plus',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();

    $this->assertDatabaseHas('tickets', [
        'assignee_id' => $developer->id,
        'ticketable_id' => $achievement->id,
        'reporter_id' => $user->id,
        'type' => TicketType::TriggeredAtWrongTime,
        'hardcore' => 1,
        'emulator_id' => $emulator->id,
        'emulator_version' => '1.16.0',
        'emulator_core' => 'mupen64plus',
        'game_hash_id' => $gameHash->id,
        'body' => 'Test description', // emulator data is not captured when an emulator record is found
    ]);
});

it('given a newly created open ticket from an emulator that can debug triggers, reports that the ticket accepts attachments', function () {
    // Arrange
    config(['feature.ticket_attachments' => true]);

    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
    Emulator::factory()->create(['name' => 'RetroArch', 'can_debug_triggers' => true]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::DidNotTrigger->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.16.0',
        'core' => 'mupen64plus',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();
    $response->assertJsonPath('canCreateAttachments', true);
});

it('given a ticket quarantined on creation, reports that the ticket does not accept attachments', function () {
    // Arrange
    config(['feature.ticket_attachments' => true]);

    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create([
        'title' => 'StarCraft 64',
        'system_id' => $system->id,
        'is_ticket_quarantine_enabled' => true, // !!
    ]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
    Emulator::factory()->create(['name' => 'RetroArch', 'can_debug_triggers' => true]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::DidNotTrigger->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.16.0',
        'core' => 'mupen64plus',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();
    $response->assertJsonPath('canCreateAttachments', false);
    expect(Ticket::find($response->json('ticketId'))->state)->toEqual(TicketState::Quarantined);
});

it('given a Standalone game, creates the ticket even though there is no associated emulator or hash', function () {
    // Arrange
    $system = System::factory()->create(['id' => System::Standalones, 'name' => 'Standalone', 'active' => true]);
    $game = Game::factory()->create(['title' => 'Cattopia', 'system_id' => $system->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::DidNotTrigger->value,
        'description' => 'The achievement did not unlock after the first journey.',
        'emulator' => null,
        'emulatorVersion' => null,
        'gameHashId' => null,
    ]);

    // Assert
    $response->assertOk();

    $ticket = Ticket::find($response->json('ticketId'));
    expect($ticket->state)->toEqual(TicketState::Open);
    expect($ticket->emulator_id)->toBeNull();
    expect($ticket->game_hash_id)->toBeNull();
    expect($ticket->body)->toEqual('The achievement did not unlock after the first journey.');
});

it('given rich presence and an emulator with no record, it formats the ticket note', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.16.0',
        'core' => 'mupen64plus',
        'gameHashId' => $gameHash->id,
        'extra' => 'eyJ0cmlnZ2VyUmljaFByZXNlbmNlIjoi8J+Qukxpbmsg8J+Xuu+4j0RlYXRoIE1vdW50YWluIOKdpO+4jzMvMyDwn5GlMS80IPCfp78wLzQg8J+RuzAvNjAg8J+QnDAvMjQg8J+SgDUg8J+VmTEyOjAwIEFN8J+MmSJ9',
    ]);

    // Assert
    $response->assertOk();

    $this->assertDatabaseHas('tickets', [
        'body' => "Test description\n\n" .
            "Rich Presence at time of trigger:\n" .
            "🐺Link 🗺️Death Mountain ❤️3/3 👥1/4 🧿0/4 👻0/60 🐜0/24 💀5 🕙12:00 AM🌙\n" .
            "Emulator: RetroArch (mupen64plus)\n" .
            'Emulator Version: 1.16.0',
    ]);
});

it('given the reporter already has an open ticket, it returns a conflict instead of a duplicate', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // !!! the user already has a ticket open !!!
    $existingTicket = Ticket::factory()->create([
        'reporter_id' => $user->id,
        'ticketable_id' => $achievement->id,
        'state' => TicketState::Open,
    ]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.9.0',
        'core' => 'genesis_plus_gx',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response
        ->assertStatus(409)
        ->assertJson([
            'message' => __('legacy.error.ticket_exists'),
            'ticketId' => $existingTicket->id,
        ]);
});

it('given an emulator with no record and no core, it embeds the emulator info in the note', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'RAP64',
        'emulatorVersion' => '1.9.0',
        // 'core' => 'genesis_plus_gx', !! commented this out on purpose, the user isn't sending it on submit
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();

    $this->assertDatabaseHas('tickets', [
        'body' => "Test description\n\n" .
            "Emulator: RAP64\n" .
            'Emulator Version: 1.9.0',
    ]);
});

it('given a restricted core, it quarantines the ticket', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Game Boy', 'active' => true]);
    $game = Game::factory()->create(['title' => 'Batman', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);
    $emulator = Emulator::factory()->create(['name' => 'RetroArch']);

    EmulatorUserAgent::create([
        'emulator_id' => $emulator->id,
        'client' => 'RetroArch',
    ]);

    EmulatorCoreRestriction::create([
        'core_name' => 'doublecherrygb_libretro',
        'support_level' => ClientSupportLevel::Warned,
        'notes' => 'known issues',
    ]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);
    PlayerSession::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'game_hash_id' => $gameHash->id,
        'user_agent' => 'RetroArch/1.19.1 (Windows) doublecherrygb_libretro/5d2ac21',
    ]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'RetroArch',
        'emulatorVersion' => '1.19.1',
        'core' => 'doublecherrygb_libretro',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();

    $this->assertDatabaseHas('tickets', [
        'ticketable_id' => $achievement->id,
        'reporter_id' => $user->id,
        'state' => TicketState::Quarantined,
    ]);
});

it('given a casual-only emulator, it quarantines the ticket', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'Nintendo 64', 'active' => true]);
    $game = Game::factory()->create(['title' => 'StarCraft 64', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);
    $emulator = Emulator::factory()->create(['name' => 'gopher64', 'softcore_only' => true]);

    EmulatorUserAgent::create([
        'emulator_id' => $emulator->id,
        'client' => 'gopher64',
    ]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);
    PlayerSession::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'game_hash_id' => $gameHash->id,
        'user_agent' => 'gopher64/1.15.0 (Windows)',
    ]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'casual',
        'issue' => TicketType::TriggeredAtWrongTime->value,
        'description' => 'Test description',
        'emulator' => 'gopher64',
        'emulatorVersion' => '1.15.0',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();

    $this->assertDatabaseHas('tickets', [
        'ticketable_id' => $achievement->id,
        'reporter_id' => $user->id,
        'state' => TicketState::Quarantined,
    ]);
});

it('given an emulator that cannot debug triggers and no player session, it quarantines the ticket', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'PlayStation 2', 'active' => true]);
    $game = Game::factory()->create(['title' => 'Resident Evil 4', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);

    Emulator::factory()->create(['name' => 'AetherSX2', 'can_debug_triggers' => false]);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

    // ... no player session ...

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::DidNotTrigger->value,
        'description' => 'Test description',
        'emulator' => 'AetherSX2',
        'emulatorVersion' => '1.5-4248',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();

    $this->assertDatabaseHas('tickets', [
        'ticketable_id' => $achievement->id,
        'reporter_id' => $user->id,
        'state' => TicketState::Quarantined,
    ]);
});

it('given a subset achievement, a session only on the parent game, and an emulator that cannot debug triggers, it quarantines the ticket', function () {
    // Arrange
    $system = System::factory()->create(['name' => 'PlayStation 2', 'active' => true]);
    $game = Game::factory()->create(['title' => 'Resident Evil 4', 'system_id' => $system->id]);
    $subset = Game::factory()->create(['title' => 'Resident Evil 4 [Subset - Bonus]', 'system_id' => $system->id]);
    $gameHash = GameHash::factory()->create(['game_id' => $game->id]);
    $developer = User::factory()->create();
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $subset->id, 'user_id' => $developer->id]);

    $emulator = Emulator::factory()->create(['name' => 'AetherSX2', 'can_debug_triggers' => false]);
    EmulatorUserAgent::create(['emulator_id' => $emulator->id, 'client' => 'AetherSX2']);

    /** @var User $user */
    $user = User::factory()->create([
        'email_verified_at' => Carbon::parse('2013-01-01'),
        'created_at' => Carbon::now()->subWeeks(2),
    ]);
    $this->actingAs($user);

    PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);
    PlayerSession::factory()->create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'game_hash_id' => $gameHash->id,
        'user_agent' => 'AetherSX2/1.5-4248 (Android)',
    ]);

    // Act
    $response = $this->postJson(route('api.ticket.store'), [
        'ticketableModel' => 'achievement',
        'ticketableId' => $achievement->id,
        'mode' => 'hardcore',
        'issue' => TicketType::DidNotTrigger->value,
        'description' => 'Test description',
        'emulator' => 'AetherSX2',
        'emulatorVersion' => '1.5-4248',
        'gameHashId' => $gameHash->id,
    ]);

    // Assert
    $response->assertOk();

    $this->assertDatabaseHas('tickets', [
        'ticketable_id' => $achievement->id,
        'reporter_id' => $user->id,
        'state' => TicketState::Quarantined,
    ]);
});

/**
 * @return array{developer: User, game: Game, tickets: Ticket[]}
 */
function createTicketIndexFixture(int $ticketCount = 3): array
{
    $developer = User::factory()->create();
    $reporter = User::factory()->create();
    $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);

    $tickets = [];
    for ($i = 0; $i < $ticketCount; $i++) {
        $tickets[] = Ticket::factory()->forAchievement($achievement)->open()->create([
            'assignee_id' => $developer->id,
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2024-01-01')->addHours($i),
        ]);
    }

    return ['developer' => $developer, 'game' => $game, 'tickets' => $tickets];
}

describe('index', function () {
    it('given a guest, they are unauthorized', function () {
        // ARRANGE
        $fixture = createTicketIndexFixture();

        // ACT
        $response = $this->getJson(route('api.ticket.index', ['scope' => 'game', 'game' => $fixture['game']->id]));

        // ASSERT
        $response->assertUnauthorized();
    });

    it('given the scope is game, tickets associated with other games are excluded', function () {
        // ARRANGE
        $fixture = createTicketIndexFixture(3);

        $otherDeveloper = User::factory()->create();
        $otherGame = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $otherAchievement = Achievement::factory()->promoted()->create([
            'game_id' => $otherGame->id,
            'user_id' => $otherDeveloper->id,
        ]);
        Ticket::factory()->forAchievement($otherAchievement)->open()->create([
            'assignee_id' => $otherDeveloper->id,
            'reporter_id' => User::factory()->create()->id,
        ]);

        $this->actingAs(User::factory()->create());

        // ACT
        $response = $this->getJson(route('api.ticket.index', ['scope' => 'game', 'game' => $fixture['game']->id]));

        // ASSERT
        $response->assertJsonPath('paginatedTickets.total', 3);
    });

    it('given scope game and a game id, the JSON has paginated tickets, every state count, and the facet counts', function () {
        // ARRANGE
        $fixture = createTicketIndexFixture(3);
        $this->actingAs(User::factory()->create());

        // ACT
        $response = $this->getJson(route('api.ticket.index', ['scope' => 'game', 'game' => $fixture['game']->id]));

        // ASSERT
        $response->assertOk();
        $response->assertJsonPath('paginatedTickets.total', 3);
        $response->assertJsonPath('paginatedTickets.perPage', 50);
        $response->assertJsonCount(3, 'paginatedTickets.items');
        $response->assertJsonStructure([
            'paginatedTickets' => ['currentPage', 'lastPage', 'perPage', 'total', 'unfilteredTotal', 'items', 'links'],
            'stateCounts' => ['unresolved', 'request', 'resolved', 'closed', 'quarantined', 'all'],
        ]);
        $response->assertJsonPath('stateCounts.unresolved', 3);
        $response->assertJsonPath('stateCounts.closed', 0);
        $response->assertJsonPath('stateCounts.all', 3);

        $response->assertJsonStructure(['facetCounts' => ['type', 'mode', 'emulator']]);
        $response->assertJsonPath('facetCounts.mode.all', 3);
        $response->assertJsonMissingPath('facetCounts.developer');

        $ids = collect($response->json('paginatedTickets.items'))->pluck('id')->all();
        $expectedIds = collect($fixture['tickets'])->sortByDesc('created_at')->pluck('id')->values()->all();
        expect($ids)->toEqual($expectedIds);
    });

    it('given grouping by game, the JSON has the grouping with correct group counts', function () {
        // ARRANGE
        $fixture = createTicketIndexFixture(3);
        $this->actingAs(User::factory()->create());

        // ACT
        $response = $this->getJson(route('api.ticket.index', ['scope' => 'all', 'group' => 'game']));

        // ASSERT
        $response->assertOk();
        $response->assertJsonPath('grouping.field', 'game');
        $response->assertJsonPath('grouping.counts', [(string) $fixture['game']->id => 3]);
    });

    it('given the scope is unset, the global list is returned', function () {
        // ARRANGE
        createTicketIndexFixture(2);
        $this->actingAs(User::factory()->create());

        // ACT
        $response = $this->getJson(route('api.ticket.index'));

        // ASSERT
        $response->assertOk();
        $response->assertJsonPath('paginatedTickets.total', 2);
    });

    it('given the scoped user is banned, a standard user cannot filter to narrow the list to their tickets', function () {
        // ARRANGE
        $fixture = createTicketIndexFixture(3);
        $fixture['developer']->update(['banned_at' => Carbon::now()]);

        $this->actingAs(User::factory()->create());

        // ACT
        $response = $this->getJson(route('api.ticket.index', [
            'scope' => 'assignedTo',
            'user' => $fixture['developer']->id,
        ]));

        // ASSERT
        $response->assertNotFound();
    });

    it('given the scoped user is banned, a developer can still narrow the list to their tickets', function () {
        // ARRANGE
        $this->seed(RolesTableSeeder::class);

        $fixture = createTicketIndexFixture(3);
        $fixture['developer']->update(['banned_at' => Carbon::now()]);

        $viewer = User::factory()->create();
        $viewer->assignRole(Role::DEVELOPER);
        $this->actingAs($viewer);

        // ACT
        $response = $this->getJson(route('api.ticket.index', [
            'scope' => 'assignedTo',
            'user' => $fixture['developer']->id,
        ]));

        // ASSERT
        $response->assertOk();
    });

    it('given the user is a developer, exposes signal data', function () {
        // ARRANGE
        $this->seed(RolesTableSeeder::class);
        $fixture = createTicketIndexFixture(1);
        PlayerSession::factory()->count(5)->create([
            'user_id' => fn () => User::factory()->create()->id,
            'game_id' => $fixture['game']->id,
            'rich_presence_updated_at' => Carbon::parse('2023-12-25'),
        ]);

        $viewer = User::factory()->create();
        $viewer->assignRole(Role::DEVELOPER);
        $this->actingAs($viewer);

        // ACT
        $response = $this->getJson(route('api.ticket.index', ['scope' => 'game', 'game' => $fixture['game']->id]));

        // ASSERT
        $response->assertOk();
        $response->assertJsonPath('paginatedTickets.items.0.signals.kinds', ['no-recent-unlocks']);
    });

    it('given the user has no developer role, does not expose signal data', function () {
        // ARRANGE
        $fixture = createTicketIndexFixture(1);
        $this->actingAs(User::factory()->create());

        // ACT
        $response = $this->getJson(route('api.ticket.index', ['scope' => 'game', 'game' => $fixture['game']->id]));

        // ASSERT
        $response->assertOk();
        $response->assertJsonCount(1, 'paginatedTickets.items');
        $response->assertJsonMissingPath('paginatedTickets.items.0.signals');
    });
});

describe('updateState', function () {
    beforeEach(function () {
        $this->seed(RolesTableSeeder::class);
    });

    it('given a user the policy rejects, responds forbidden and does not mutate the ticket', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        $stranger = User::factory()->create();
        $this->actingAs($stranger);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::ClosedMistaken->value,
        ]);

        // ASSERT
        $response->assertForbidden();

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Open);
        expect($ticket->resolver_id)->toBeNull();
        expect($ticket->resolution)->toBeNull();
    });

    it('given a developer resolves an open ticket, records the state, resolver, and resolution and posts the Server comment', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create(['display_name' => 'Scott']);
        $developer->assignRole(Role::DEVELOPER);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'Fixed in the latest revision.',
        ]);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Resolved->value,
        ]);

        // ASSERT
        $response->assertOk();
        $response->assertJson(['message' => __('legacy.success.update')]);

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Resolved);
        expect($ticket->resolver_id)->toEqual($developer->id);
        expect($ticket->resolution)->toEqual(TicketResolution::Fixed);
        expect($ticket->resolved_at)->not->toBeNull();

        $comment = Comment::where('commentable_type', CommentableType::Ticket)
            ->where('commentable_id', $ticket->id)
            ->where('user_id', '!=', $developer->id)
            ->sole();
        expect($comment->body)->toEqual('Ticket resolved as fixed by Scott.');
    });

    it('given a developer closes a ticket whose reporter probably had the old logic loaded, sets suggested_resolution to already fixed', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $firstTrigger = Trigger::factory()->create(['triggerable_type' => TriggerableType::Achievement, 'triggerable_id' => $achievement->id, 'created_at' => Carbon::parse('2026-05-01 12:00:00')]);
        Trigger::factory()->create(['triggerable_type' => TriggerableType::Achievement, 'triggerable_id' => $achievement->id, 'version' => 2, 'parent_id' => $firstTrigger->id, 'created_at' => Carbon::parse('2026-05-30 14:00:00')]);
        $reporter = User::factory()->create();
        PlayerSession::factory()->create(['user_id' => $reporter->id, 'game_id' => $game->id, 'created_at' => Carbon::parse('2026-05-30 12:00:00')]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'This was fixed two days before your report.',
        ]);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::AlreadyFixed->value,
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->resolution)->toEqual(TicketResolution::AlreadyFixed);
        expect($ticket->suggested_resolution)->toEqual(TicketResolution::AlreadyFixed);
    });

    it('given a developer closes a ticket whose logic change probably fixed an earlier ticket, sets suggested_resolution to covered by another ticket', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $game = Game::factory()->create(['system_id' => System::factory()->create()->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $firstTrigger = Trigger::factory()->create(['triggerable_type' => TriggerableType::Achievement, 'triggerable_id' => $achievement->id, 'created_at' => Carbon::parse('2026-05-01 12:00:00')]);
        Trigger::factory()->create(['triggerable_type' => TriggerableType::Achievement, 'triggerable_id' => $achievement->id, 'version' => 2, 'parent_id' => $firstTrigger->id, 'created_at' => Carbon::parse('2026-05-30 14:00:00')]);
        $earlierTicket = Ticket::factory()->forAchievement($achievement)->resolved()->create([
            'created_at' => Carbon::parse('2026-05-28 12:00:00'),
            'resolution' => TicketResolution::Fixed,
            'resolved_at' => Carbon::parse('2026-05-30 14:05:00'),
        ]);
        $reporter = User::factory()->create();
        PlayerSession::factory()->create(['user_id' => $reporter->id, 'game_id' => $game->id, 'created_at' => Carbon::parse('2026-05-30 12:00:00')]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'This is the same problem as the earlier ticket.',
        ]);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::CoveredByAnotherTicket->value,
            'coveringTicketId' => $earlierTicket->id,
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->resolution)->toEqual(TicketResolution::CoveredByAnotherTicket);
        expect($ticket->suggested_resolution)->toEqual(TicketResolution::CoveredByAnotherTicket);
    });

    it('given a reporter closes their own ticket, does not send them an email notification', function () {
        // ARRANGE
        Notification::fake();

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create(['preferences_bitfield' => 1 << UserPreference::EmailOn_TicketActivity]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
        ]);

        $this->actingAs($reporter);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::ClosedMistaken->value,
        ]);

        // ASSERT
        $response->assertOk();
        expect($ticket->refresh()->state)->toEqual(TicketState::Closed);
        Notification::assertNotSentTo($reporter, TicketStatusUpdatedNotification::class);
    });

    it('given a reporter is muted, allows them to close their own ticket', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create(['muted_until' => Carbon::now()->addWeek()]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
        ]);

        $this->actingAs($reporter);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::ClosedMistaken->value,
        ]);

        // ASSERT
        $response->assertOk();
        expect($ticket->refresh()->state)->toEqual(TicketState::Closed);
    });

    it('given a muted reporter tries to reopen their ticket, responds forbidden', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create(['muted_until' => Carbon::now()->addWeek()]);
        $ticket = Ticket::factory()->forAchievement($achievement)->request()->create([
            'reporter_id' => $reporter->id,
        ]);

        $this->actingAs($reporter);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Reopen->value,
        ]);

        // ASSERT
        $response->assertForbidden();
        expect($ticket->refresh()->state)->toEqual(TicketState::Request);
    });

    it('given a developer closes a ticket and includes a note, the note is posted ahead of the automated Server comment', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create(['display_name' => 'Scott']);
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::ClosedOther->value,
            'note' => 'This is being replaced by a revision.',
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Closed);
        expect($ticket->resolution)->toEqual(TicketResolution::Other);

        $comments = Comment::where('commentable_type', CommentableType::Ticket)
            ->where('commentable_id', $ticket->id)
            ->orderBy('id')
            ->pluck('body')
            ->all();
        expect($comments)->toEqual([
            'This is being replaced by a revision.',
            'Ticket closed by Scott. Reason: "See the comments".',
        ]);
    });

    it('given a developer closes a ticket and includes a note, the reporter receives a status email', function () {
        // ARRANGE
        Notification::fake();
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create(['preferences_bitfield' => 1 << UserPreference::EmailOn_TicketActivity]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::WrongRom->value,
            'note' => 'Please use the No-Intro ROM linked on the game page.',
        ]);

        // ASSERT
        $response->assertOk();

        Notification::assertSentTo($reporter, TicketStatusUpdatedNotification::class);
    });

    it('given a developer approves a quarantined ticket, reopens it and notes the approval', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->quarantined()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create(['display_name' => 'Scott']);
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Reopen->value,
        ]);

        // ASSERT
        $response->assertOk();

        expect($ticket->refresh()->state)->toEqual(TicketState::Open);

        $comment = Comment::where('commentable_type', CommentableType::Ticket)
            ->where('commentable_id', $ticket->id)
            ->sole();
        expect($comment->body)->toEqual('Ticket approved by Scott.');
    });

    it('given a developer reopens a resolved ticket, wipes the resolver and resolution', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $previousResolver = User::factory()->create();
        $ticket = Ticket::factory()->forAchievement($achievement)->resolved()->create([
            'reporter_id' => User::factory()->create()->id,
            'resolver_id' => $previousResolver->id,
            'resolution' => TicketResolution::Fixed,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Reopen->value,
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Open);
        expect($ticket->resolver_id)->toBeNull();
        expect($ticket->resolution)->toBeNull();
        expect($ticket->resolved_at)->toBeNull();
    });

    it('given a reporter marks their own open ticket as mistaken, closes it', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create();
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
        ]);

        $this->actingAs($reporter);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::ClosedMistaken->value,
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Closed);
        expect($ticket->resolution)->toEqual(TicketResolution::MistakenReport);
    });

    it('given a reporter tries to resolve their own ticket, responds forbidden', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create();
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
        ]);

        $this->actingAs($reporter);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Resolved->value,
        ]);

        // ASSERT
        $response->assertForbidden();

        expect($ticket->refresh()->state)->toEqual(TicketState::Open);
    });

    it('given an unknown action string, responds unprocessable', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => 'closed-eternally',
        ]);

        // ASSERT
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['action']);
    });

    it('given a developer who tries an action the ticket state does not allow, responds forbidden and leaves the ticket alone', function (TicketState $state, TicketAction $action) {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'reporter_id' => User::factory()->create()->id,
            'state' => $state,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => $action->value,
        ]);

        // ASSERT
        $response->assertForbidden();

        expect($ticket->refresh()->state)->toEqual($state);
        expect($achievement->refresh()->is_promoted)->toBeTrue();
    })->with([
        'reopen an open ticket' => [TicketState::Open, TicketAction::Reopen],
        'resolve a quarantined ticket' => [TicketState::Quarantined, TicketAction::Resolved],
        'demote a resolved ticket' => [TicketState::Resolved, TicketAction::Demoted],
    ]);

    it('given a developer requests more information on a ticket with no comments, the ticket moves to Request', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Request->value,
        ]);

        // ASSERT
        $response->assertOk();

        expect($ticket->refresh()->state)->toEqual(TicketState::Request);
    });

    it('given a developer who closes as unable to debug on a ticket whose emulator can debug triggers, responds forbidden', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $emulator = Emulator::factory()->create(['can_debug_triggers' => true]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'emulator_id' => $emulator->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::UnableToDebug->value,
        ]);

        // ASSERT
        $response->assertForbidden();

        expect($ticket->refresh()->state)->toEqual(TicketState::Open);
    });

    it('given a developer who is not the assignee asks for information, the ticket gets auto-assigned to them', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'Which level were you on?',
        ]);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Request->value,
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Request);
        expect($ticket->assignee_id)->toEqual($developer->id);
        expect($ticket->auditLog()->where('event', Ticket::CLAIMED_EVENT)->where('causer_id', $developer->id)->count())->toEqual(1);
    });

    it('given the commenter had unsubscribed from the ticket, requesting information subscribes them again', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $formerDeveloper = User::factory()->create();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $formerDeveloper->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $formerDeveloper->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'Which level were you on?',
        ]);

        $subscriptionService = new SubscriptionService();
        $subscriptionService->updateSubscription($developer, SubscriptionSubjectType::Ticket, $ticket->id, false);
        expect($subscriptionService->isSubscribed($developer, SubscriptionSubjectType::Ticket, $ticket->id))->toBeFalse();

        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Request->value,
        ]);

        // ASSERT
        $response->assertOk();

        expect($subscriptionService->isSubscribed($developer, SubscriptionSubjectType::Ticket, $ticket->id))->toBeTrue();
    });

    it('given an idle developer maintains the achievement, requesting information notifies them that the ticket was claimed', function () {
        // ARRANGE
        Notification::fake();
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create(['preferences_bitfield' => 1 << UserPreference::EmailOn_TicketActivity]);
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
            'created_at' => now(),
        ]);

        $this->travel(14)->days();

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'Which level were you on?',
        ]);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Request->value,
        ]);

        // ASSERT
        $response->assertOk();

        expect($ticket->refresh()->assignee_id)->toEqual($developer->id);
        Notification::assertSentTo($maintainer, TicketClaimChangedNotification::class);
    });

    it('given the assignee is a developer who commented an hour ago, another dev asking for information does not auto-reassign the ticket', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
            'created_at' => now()->subDays(30),
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $maintainer->id,
            'body' => 'Looking into this now.',
            'created_at' => now()->subHour(),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'Which level were you on?',
        ]);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Request->value,
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Request);
        expect($ticket->assignee_id)->toEqual($maintainer->id);
    });

    it('given the assignee wrote the latest comment, another dev asking for information does not auto-reassign the ticket', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $maintainer->id,
            'body' => 'Which emulator core were you using?',
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->patchJson(route('api.ticket.state.update', $ticket), [
            'action' => TicketAction::Request->value,
        ]);

        // ASSERT
        $response->assertOk();

        $ticket->refresh();
        expect($ticket->state)->toEqual(TicketState::Request);
        expect($ticket->assignee_id)->toEqual($maintainer->id);
    });
});

describe('claim', function () {
    beforeEach(function () {
        $this->seed(RolesTableSeeder::class);
    });

    it('given the assignee is no longer a dev anymore, any dev is free to claim the ticket', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $formerDeveloper = User::factory()->create();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $formerDeveloper->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $formerDeveloper->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->postJson(route('api.ticket.claim.store', $ticket));

        // ASSERT
        $response->assertNoContent();

        expect($ticket->refresh()->assignee_id)->toEqual($developer->id);
        expect($ticket->auditLog()->where('event', Ticket::CLAIMED_EVENT)->where('causer_id', $developer->id)->count())->toEqual(1);
    });

    it('given a dev claims a ticket they have never commented on, they are still subscribed to its emails', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $formerDeveloper = User::factory()->create();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $formerDeveloper->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $formerDeveloper->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        $subscriptionService = new SubscriptionService();
        expect($subscriptionService->isSubscribed($developer, SubscriptionSubjectType::Ticket, $ticket->id))->toBeFalse();

        // ACT
        $response = $this->postJson(route('api.ticket.claim.store', $ticket));

        // ASSERT
        $response->assertNoContent();

        expect($subscriptionService->isSubscribed($developer, SubscriptionSubjectType::Ticket, $ticket->id))->toBeTrue();
    });

    it('given the assignee has been idle for 14 days, another dev may claim the ticket', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
            'created_at' => now(),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);

        $this->travel(14)->days();
        $this->actingAs($developer);

        // ACT
        $response = $this->postJson(route('api.ticket.claim.store', $ticket));

        // ASSERT
        $response->assertNoContent();

        expect($ticket->refresh()->assignee_id)->toEqual($developer->id);
    });

    it('given the ticket is waiting on something from the reporter, the idle clock is paused', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->request()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
            'created_at' => now()->subDays(30),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        // ACT
        $response = $this->postJson(route('api.ticket.claim.store', $ticket));

        // ASSERT
        $response->assertForbidden();

        expect($ticket->refresh()->assignee_id)->toEqual($maintainer->id);
    });

    it('given a dev claimed, closed, reopened, and then released a ticket, they may claim it again right away', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
            'created_at' => now()->subDays(30),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        $this->postJson(route('api.ticket.claim.store', $ticket))->assertNoContent();
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $developer->id,
            'body' => 'Fixed in the latest logic.',
        ]);
        $this->patchJson(route('api.ticket.state.update', $ticket), ['action' => TicketAction::Resolved->value])->assertOk();
        $this->patchJson(route('api.ticket.state.update', $ticket), ['action' => TicketAction::Reopen->value])->assertOk();
        $this->deleteJson(route('api.ticket.claim.destroy', $ticket))->assertNoContent();

        // ACT
        $response = $this->postJson(route('api.ticket.claim.store', $ticket));

        // ASSERT
        $response->assertNoContent();

        expect($ticket->refresh()->assignee_id)->toEqual($developer->id);
    });

    it('given a developer assignee whose ticket was just reopened, another dev may not claim it yet', function () {
        // ARRANGE
        User::factory()->create(['username' => 'Server', 'display_name' => 'Server']);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->resolved()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $maintainer->id,
            'created_at' => now()->subDays(30),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        $this->actingAs($developer);

        $this->patchJson(route('api.ticket.state.update', $ticket), ['action' => TicketAction::Reopen->value])->assertOk();

        // ACT
        $response = $this->postJson(route('api.ticket.claim.store', $ticket));

        // ASSERT
        $response->assertForbidden();

        expect($ticket->refresh()->assignee_id)->toEqual($maintainer->id);
    });
});

describe('releaseClaim', function () {
    beforeEach(function () {
        $this->seed(RolesTableSeeder::class);
    });

    it('given the claimant releases their claim, the ticket is reassigned to the maintainer', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);

        $claimant = User::factory()->create();
        $claimant->assignRole(Role::DEVELOPER);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $claimant->id,
        ]);
        $this->actingAs($claimant);

        // ACT
        $response = $this->deleteJson(route('api.ticket.claim.destroy', $ticket));

        // ASSERT
        $response->assertNoContent();

        expect($ticket->refresh()->assignee_id)->toEqual($maintainer->id);
        expect($ticket->auditLog()->where('event', Ticket::CLAIM_RELEASED_EVENT)->where('causer_id', $claimant->id)->count())->toEqual(1);
    });

    it('given a dev who is not the claimant, the server returns forbidden', function () {
        // ARRANGE
        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $maintainer = User::factory()->create();
        $maintainer->assignRole(Role::DEVELOPER);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $maintainer->id]);

        $claimant = User::factory()->create();
        $claimant->assignRole(Role::DEVELOPER);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'assignee_id' => $claimant->id,
        ]);

        $otherDeveloper = User::factory()->create();
        $otherDeveloper->assignRole(Role::DEVELOPER);
        $this->actingAs($otherDeveloper);

        // ACT
        $response = $this->deleteJson(route('api.ticket.claim.destroy', $ticket));

        // ASSERT
        $response->assertForbidden();

        expect($ticket->refresh()->assignee_id)->toEqual($claimant->id);
    });
});
