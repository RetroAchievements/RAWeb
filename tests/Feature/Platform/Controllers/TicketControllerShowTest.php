<?php

declare(strict_types=1);

use App\Community\Enums\CommentableType;
use App\Community\Enums\TicketResolution;
use App\Community\Enums\TicketSignalVerdict;
use App\Community\Enums\TicketState;
use App\Community\Enums\TicketType;
use App\Models\Achievement;
use App\Models\AchievementMaintainer;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Emulator;
use App\Models\EmulatorUserAgent;
use App\Models\Game;
use App\Models\GameHash;
use App\Models\Leaderboard;
use App\Models\LeaderboardEntry;
use App\Models\PlayerAchievement;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\Role;
use App\Models\System;
use App\Models\Ticket;
use App\Models\TicketVerdictAccuracyResult;
use App\Models\Trigger;
use App\Models\User;
use App\Platform\Actions\AssociateAchievementSetToGameAction;
use App\Platform\Actions\UpsertGameCoreAchievementSetFromLegacyFlagsAction;
use App\Platform\Enums\AchievementSetType;
use App\Platform\Enums\AttachmentKind;
use App\Platform\Enums\TriggerableType;
use App\Support\Attachments\AttachmentFileName;
use Carbon\Carbon;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\seed;

uses(LazilyRefreshDatabase::class);

function createTicketShowPageGame(): Game
{
    $system = System::factory()->create();

    return Game::factory()->create(['system_id' => $system->id]);
}

describe('Redirects and Errors', function () {
    it('given a guest, redirects to login', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create();

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertRedirect(route('login'));
    });

    it('given a ticket whose ticketable is gone, returns a 404', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create();
        $achievement->delete();

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertNotFound();
    });
});

describe('Achievement Ticket Props', function () {
    it('given an open achievement ticket, includes ticket, trigger versions, and related tickets in props', function () {
        // ARRANGE
        $developer = User::factory()->create();
        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create([
            'game_id' => $game->id,
            'user_id' => $developer->id,
            'description' => 'Complete Level 3 without taking damage',
        ]);

        $reportedTrigger = Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 1,
        ]);
        $currentTrigger = Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 2,
            'parent_id' => $reportedTrigger->id,
        ]);
        $achievement->update(['trigger_id' => $currentTrigger->id]);

        $emulator = Emulator::factory()->create(['name' => 'RetroArch']);
        $gameHash = GameHash::factory()->create(['game_id' => $game->id, 'md5' => 'e7b1a2c3d4f560718293a4b5c6d7e8f9']);

        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => $developer->id,
            'reporter_id' => $reporter->id,
            'trigger_id' => $reportedTrigger->id,
            'emulator_id' => $emulator->id,
            'emulator_version' => '1.20.0',
            'emulator_core' => 'snes9x',
            'game_hash_id' => $gameHash->id,
            'hardcore' => true,
            'created_at' => Carbon::parse('2024-03-10 12:00:00'),
        ]);

        $otherOpenTicket = Ticket::factory()->forAchievement($achievement)->create(['state' => TicketState::Request]);
        $otherClosedTicket = Ticket::factory()->forAchievement($achievement)->closed()->create([
            'resolution' => TicketResolution::MistakenReport,
        ]);

        PlayerAchievement::factory()->create([
            'user_id' => User::factory()->create()->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => Carbon::parse('2024-03-15 08:30:00'),
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => User::factory()->create()->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => Carbon::parse('2024-02-01 10:15:00'),
            'unlocked_hardcore_at' => null,
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('ticket/[ticket]')
            ->where('ticket.id', $ticket->id)
            ->where('ticket.ticketableType', 'achievement')
            ->where('ticket.state', 'open')
            ->where('ticket.type', 'did_not_trigger')
            ->where('ticket.hardcore', true)
            ->has('ticket.createdAt')
            ->missing('ticket.resolvedAt')
            ->where('ticket.reporter.displayName', $reporter->display_name)
            ->where('ticket.reporter.isGone', false)
            ->missing('ticket.reporter.id')
            ->where('isViewerReporter', false)
            ->where('ticket.assignee.displayName', $developer->display_name)
            ->where('ticket.isClaimed', false)
            ->missing('ticket.resolver')
            ->where('ticket.emulator.name', 'RetroArch')
            ->where('ticket.emulatorVersion', '1.20.0')
            ->where('ticket.emulatorCore', 'snes9x')
            ->where('ticket.gameHash.md5', 'e7b1a2c3d4f560718293a4b5c6d7e8f9')
            ->where('ticket.ticketableId', $achievement->id)
            ->where('ticket.game.id', $game->id)
            ->has('ticket.game.badgeUrl')
            ->where('achievement.id', $achievement->id)
            ->where('achievement.points', $achievement->points)
            ->where('ticketableDescription', 'Complete Level 3 without taking damage')
            ->missing('leaderboard')
            ->where('ticket.ticketableBadgeUrl', $achievement->badge_url)
            ->has('relatedTickets', 2)
            ->has('relatedTickets.0.createdAt')
            ->where('relatedTickets', fn ($relatedTickets) => collect($relatedTickets)
                ->sortBy('id')
                ->map(fn (array $item) => [$item['id'], $item['state'], $item['resolution'] ?? null])
                ->values()
                ->all() === [
                    [$otherOpenTicket->id, 'request', null],
                    [$otherClosedTicket->id, 'closed', 'mistaken_report'],
                ]
            )
            ->missing('reporterUnlock')
            ->where('unlocksSinceReported', 1)
            ->where('reportedTriggerVersion', 1)
            ->where('currentTriggerVersion', 2)
            ->where('ticket.assignee.isGone', false)
            ->missing('maintainer')
            ->missing('claimExpiresAt')
            ->missing('reporterLeaderboardEntry')
            ->missing('leaderboardEntryCount')
        );
    });

    it('counts the other unresolved and resolved tickets for the same game', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $otherAchievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $leaderboard = Leaderboard::factory()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create();

        Ticket::factory()->forAchievement($otherAchievement)->open()->create();
        Ticket::factory()->forAchievement($otherAchievement)->request()->create();
        Ticket::factory()->forLeaderboard($leaderboard)->open()->create();
        Ticket::factory()->forAchievement($otherAchievement)->resolved()->create();
        Ticket::factory()->forAchievement($otherAchievement)->closed()->create();
        Ticket::factory()->forAchievement($otherAchievement)->quarantined()->create();

        $otherGameAchievement = Achievement::factory()->promoted()->create(['game_id' => createTicketShowPageGame()->id]);
        Ticket::factory()->forAchievement($otherGameAchievement)->open()->create();

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('siblingUnresolvedTicketCount', 3)
            ->where('siblingResolvedTicketCount', 1)
        );
    });

    it('given an active maintainer who is not the achievement developer, the maintainer is included', function () {
        // ARRANGE
        $developer = User::factory()->create();
        $maintainer = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);
        AchievementMaintainer::create([
            'achievement_id' => $achievement->id,
            'user_id' => $maintainer->id,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => $maintainer->id,
            'reporter_id' => User::factory()->create()->id,
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('ticket.assignee.displayName', $maintainer->display_name)
            ->where('ticket.isClaimed', false)
            ->where('achievement.developer.displayName', $developer->display_name)
            ->where('achievement.developer.isGone', false)
            ->where('maintainer.displayName', $maintainer->display_name)
        );
    });

    it('given a ticket claimed by another developer, it is marked claimed and shows when the claim expires', function () {
        // ARRANGE
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00'));
        seed(RolesTableSeeder::class);

        $developer = User::factory()->create();
        $claimant = User::factory()->create();
        $claimant->assignRole(Role::DEVELOPER);
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'user_id' => $developer->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'assignee_id' => $claimant->id,
            'reporter_id' => User::factory()->create()->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('ticket.assignee.displayName', $claimant->display_name)
            ->where('ticket.isClaimed', true)
            ->missing('maintainer')
            ->where('claimExpiresAt', Carbon::parse('2026-06-15 23:59:59')->toIso8601String())
        );
    });

    it('given manual unlocks and a later logic change, counts only unlocks before the logic change', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

        $originalTrigger = Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 1,
            'created_at' => Carbon::parse('2025-02-01 12:00:00'),
        ]);
        $reportedTrigger = Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 2,
            'parent_id' => $originalTrigger->id,
            'created_at' => Carbon::parse('2025-03-01 12:00:00'),
        ]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'created_at' => Carbon::parse('2025-04-01 12:00:00'),
        ]);
        Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 3,
            'parent_id' => $reportedTrigger->id,
            'created_at' => Carbon::parse('2025-04-20 12:00:00'),
        ]);

        PlayerAchievement::factory()->create([
            'user_id' => User::factory()->create()->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => Carbon::parse('2025-04-05 12:00:00'), // !! before logic change
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => User::factory()->create()->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => Carbon::parse('2025-04-06 12:00:00'),
            'unlocker_id' => User::factory()->create()->id, // !! manual unlock
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => User::factory()->create()->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => Carbon::parse('2025-04-25 12:00:00'), // !! after logic change
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => User::factory()->create()->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => Carbon::parse('2025-04-10 12:00:00'), // !! casual before logic change
            'unlocked_hardcore_at' => Carbon::parse('2025-04-28 12:00:00'), // !! hardcore after logic change
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('unlocksSinceReported', 2)
            ->where('logicChangedAfterReportAt', fn (string $changedAt) => Carbon::parse($changedAt)->equalTo('2025-04-20 12:00:00'))
        );
    });

    it('given a quarantined achievement ticket, omits unlocksSinceReported', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->quarantined()->create([
            'assignee_id' => User::factory()->create()->id,
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('ticket.state', 'quarantined')
            ->missing('unlocksSinceReported')
        );
    });

    it('given the reporter probably had the old logic loaded, sets props correctly', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $firstTrigger = Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'created_at' => Carbon::parse('2026-05-01 12:00:00'),
        ]);
        Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 2,
            'parent_id' => $firstTrigger->id,
            'created_at' => Carbon::parse('2026-05-30 14:00:00'),
        ]);
        $reporter = User::factory()->create();
        PlayerSession::factory()->create([
            'user_id' => $reporter->id,
            'game_id' => $game->id,
            'created_at' => Carbon::parse('2026-05-30 12:00:00'), // !! before the logic change
        ]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        actingAs($developer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('alreadyFixedEvidence.reporterSessionStartedAt', fn (string $startedAt) => Carbon::parse($startedAt)->equalTo('2026-05-30 12:00:00'))
            ->where('alreadyFixedEvidence.logicChangedAt', fn (string $changedAt) => Carbon::parse($changedAt)->equalTo('2026-05-30 14:00:00'))
            ->missing('alreadyFixedEvidence.coveringTicketId')
        );
    });

    it('given the logic change probably fixed an earlier ticket, identifies that ticket as the covering ticket', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $firstTrigger = Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'created_at' => Carbon::parse('2026-05-01 12:00:00'),
        ]);
        Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 2,
            'parent_id' => $firstTrigger->id,
            'created_at' => Carbon::parse('2026-05-30 14:00:00'),
        ]);
        $earlierTicket = Ticket::factory()->forAchievement($achievement)->resolved()->create([
            'created_at' => Carbon::parse('2026-05-28 12:00:00'), // !! before the logic change
            'resolution' => TicketResolution::Fixed,
            'resolved_at' => Carbon::parse('2026-05-30 14:05:00'), // !! after the logic change
        ]);
        $reporter = User::factory()->create();
        PlayerSession::factory()->create([
            'user_id' => $reporter->id,
            'game_id' => $game->id,
            'created_at' => Carbon::parse('2026-05-30 12:00:00'),
        ]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        actingAs($developer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('alreadyFixedEvidence.coveringTicketId', $earlierTicket->id)
        );
    });

    it('given the earlier tickets were not fixed by the logic change, does not identify either as the covering ticket', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $firstTrigger = Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'created_at' => Carbon::parse('2026-05-01 12:00:00'),
        ]);
        Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 2,
            'parent_id' => $firstTrigger->id,
            'created_at' => Carbon::parse('2026-05-30 14:00:00'),
        ]);
        Ticket::factory()->forAchievement($achievement)->open()->create([
            'created_at' => Carbon::parse('2026-05-28 12:00:00'), // !! before the logic change, but never resolved
        ]);
        Ticket::factory()->forAchievement($achievement)->resolved()->create([
            'created_at' => Carbon::parse('2026-05-27 12:00:00'),
            'resolution' => TicketResolution::Fixed,
            'resolved_at' => Carbon::parse('2026-05-30 13:00:00'), // !! resolved before the logic change
        ]);
        $reporter = User::factory()->create();
        PlayerSession::factory()->create([
            'user_id' => $reporter->id,
            'game_id' => $game->id,
            'created_at' => Carbon::parse('2026-05-30 12:00:00'),
        ]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        actingAs($developer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('alreadyFixedEvidence')
            ->missing('alreadyFixedEvidence.coveringTicketId')
        );
    });
});

describe('Leaderboard Ticket Props', function () {
    it('given a leaderboard ticket where the reporter has an entry, includes the leaderboard and the reporter entry in props', function () {
        // ARRANGE
        $developer = User::factory()->create();
        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $leaderboard = Leaderboard::factory()->create([
            'game_id' => $game->id,
            'author_id' => $developer->id,
            'format' => 'SCORE',
            'rank_asc' => false,
        ]);

        LeaderboardEntry::factory()->create([
            'leaderboard_id' => $leaderboard->id,
            'user_id' => User::factory()->create()->id,
            'score' => 9500,
        ]);
        LeaderboardEntry::factory()->create([
            'leaderboard_id' => $leaderboard->id,
            'user_id' => $reporter->id,
            'score' => 3850,
        ]);

        $ticket = Ticket::factory()->forLeaderboard($leaderboard)->resolved()->create([
            'assignee_id' => null,
            'reporter_id' => $reporter->id,
            'resolver_id' => $developer->id,
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('ticket/[ticket]')
            ->where('ticket.ticketableType', 'leaderboard')
            ->where('ticket.state', 'resolved')
            ->has('ticket.resolvedAt')
            ->where('ticket.resolver.displayName', $developer->display_name)
            ->where('ticket.ticketableId', $leaderboard->id)
            ->missing('achievement')
            ->where('leaderboard.id', $leaderboard->id)
            ->where('leaderboard.format', 'SCORE')
            ->where('leaderboard.rankAsc', false)
            ->where('leaderboard.developer.displayName', $developer->display_name)
            ->where('leaderboard.developer.isGone', false)
            ->where('ticketableDescription', $leaderboard->description)
            ->where('ticket.game.badgeUrl', $game->badge_url)
            ->where('reporterLeaderboardEntry.formattedScore', '003850')
            ->where('reporterLeaderboardEntry.rank', 2)
            ->where('leaderboardEntryCount', 2)
            ->missing('unlocksSinceReported')
            ->missing('reportedTriggerVersion')
            ->missing('currentTriggerVersion')
            ->missing('maintainer')
        );
    });

    it('given a leaderboard ticket where the reporter has no entry, omits the reporter entry and entry count', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $leaderboard = Leaderboard::factory()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forLeaderboard($leaderboard)->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->missing('reporterLeaderboardEntry')
            ->missing('leaderboardEntryCount')
        );
    });
});

describe('Same Reporter Ticket Props', function () {
    it('given the reporter created other tickets for the game and/or its subsets, lists the nearest ones first', function () {
        // ARRANGE
        $reporter = User::factory()->create();
        $baseGame = createTicketShowPageGame();
        $subsetGame = Game::factory()->create(['system_id' => $baseGame->system_id]);
        $otherGame = createTicketShowPageGame();
        $viewedAchievement = Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $nearbyAchievement = Achievement::factory()->promoted()->create(['game_id' => $baseGame->id, 'title' => 'Hookshot']);
        $subsetAchievement = Achievement::factory()->promoted()->create(['game_id' => $subsetGame->id, 'title' => 'Zora Tunic']);
        $otherGameAchievement = Achievement::factory()->promoted()->create(['game_id' => $otherGame->id]);
        $baseLeaderboard = Leaderboard::factory()->create(['game_id' => $baseGame->id, 'title' => 'Time Attack']);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($subsetGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $subsetGame, AchievementSetType::Bonus, 'Bonus');

        $ticket = Ticket::factory()->forAchievement($viewedAchievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-10 12:00:00'),
        ]);
        $sameAchievementTicket = Ticket::factory()->forAchievement($viewedAchievement)->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-10 12:05:00'),
        ]);
        $subsetTicket = Ticket::factory()->forAchievement($subsetAchievement)->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-03-01 12:00:00'),
        ]);
        $nearbyTicket = Ticket::factory()->forAchievement($nearbyAchievement)->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-06-10 12:20:00'),
        ]);
        $laterLeaderboardTicket = Ticket::factory()->forLeaderboard($baseLeaderboard)->create([
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2026-12-01 12:00:00'),
        ]);
        Ticket::factory()->forAchievement($nearbyAchievement)->create(['reporter_id' => User::factory()->create()->id]);
        Ticket::factory()->forAchievement($otherGameAchievement)->create(['reporter_id' => $reporter->id]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('reporterGameTickets', 3)
            ->where('reporterGameTickets.0.id', $nearbyTicket->id)
            ->where('reporterGameTickets.0.ticketableTitle', 'Hookshot')
            ->where('reporterGameTickets.1.id', $subsetTicket->id)
            ->where('reporterGameTickets.1.ticketableTitle', 'Zora Tunic')
            ->where('reporterGameTickets.2.id', $laterLeaderboardTicket->id)
            ->where('reporterGameTickets.2.ticketableTitle', 'Time Attack')
            ->where('relatedTickets.0.id', $sameAchievementTicket->id)
            ->where('relatedTickets.0.reporter.displayName', $reporter->display_name)
        );
    });

    it('given a subset ticket, also sends the reporter\'s tickets for the base game', function () {
        // ARRANGE
        $reporter = User::factory()->create();
        $baseGame = createTicketShowPageGame();
        $subsetGame = Game::factory()->create(['system_id' => $baseGame->system_id]);
        $baseAchievement = Achievement::factory()->promoted()->create(['game_id' => $baseGame->id]);
        $subsetAchievement = Achievement::factory()->promoted()->create(['game_id' => $subsetGame->id]);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($baseGame);
        (new UpsertGameCoreAchievementSetFromLegacyFlagsAction())->execute($subsetGame);
        (new AssociateAchievementSetToGameAction())->execute($baseGame, $subsetGame, AchievementSetType::Bonus, 'Bonus');

        $ticket = Ticket::factory()->forAchievement($subsetAchievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
        ]);
        $baseGameTicket = Ticket::factory()->forAchievement($baseAchievement)->create(['reporter_id' => $reporter->id]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('reporterGameTickets', 1)
            ->where('reporterGameTickets.0.id', $baseGameTicket->id)
        );
    });
});

describe('Reporter Unlock Props', function () {
    it('given the reporter unlocked the achievement, only roles that can see player history receive the unlock', function (?string $role, bool $expected) {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2024-04-01 00:00:00'),
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $reporter->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => Carbon::parse('2024-04-01 02:15:00'),
            'unlocked_hardcore_at' => null,
        ]);

        $viewer = User::factory()->create();
        if ($role) {
            $viewer->assignRole($role);
        }
        actingAs($viewer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $expected
            ? $page
                ->has('reporterUnlock.unlockedAt')
                ->where('reporterUnlock.isHardcore', false)
                ->missing('reporterUnlock.unlocker')
            : $page->missing('reporterUnlock')
        );
    })->with([
        'developer' => [Role::DEVELOPER, true],
        'cheat investigator' => [Role::CHEAT_INVESTIGATOR, true],
        'normal player' => [null, false],
    ]);

    it('given a manual unlock for the reporter, includes the awarding user in props', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $reporter = User::factory()->create();
        $awarder = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $reporter->id,
            'achievement_id' => $achievement->id,
            'unlocker_id' => $awarder->id,
        ]);

        $viewer = User::factory()->create();
        $viewer->assignRole(Role::DEVELOPER);
        actingAs($viewer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('reporterUnlock.unlocker.displayName', $awarder->display_name)
        );
    });
});

describe('Reporter Manual Unlock Request Prop', function () {
    it('given a closed achievement ticket, offers its reporter a manual unlock request only when both the close reason and their unlock allow it', function (
        TicketResolution $resolution,
        bool $isHardcoreReport,
        ?string $reporterUnlockMode,
        bool $isViewerReporter,
        bool $expected,
    ) {
        // ARRANGE
        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->closed()->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
            'resolution' => $resolution,
            'hardcore' => $isHardcoreReport,
        ]);

        if ($reporterUnlockMode) {
            PlayerAchievement::factory()->create([
                'user_id' => $reporter->id,
                'achievement_id' => $achievement->id,
                'unlocked_at' => now()->subHour(),
                'unlocked_hardcore_at' => $reporterUnlockMode === 'hardcore-recorded' ? now()->subHour() : null,
            ]);
        }

        actingAs($isViewerReporter ? $reporter : User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->where('shouldOfferManualUnlock', $expected));
    })->with([
        'network problems with no unlock recorded' => [TicketResolution::NetworkProblems, false, null, true, true],
        'hardcore ticket with only a casual unlock recorded' => [TicketResolution::NetworkProblems, true, 'casual-recorded', true, true],
        'hardcore ticket with a hardcore unlock recorded' => [TicketResolution::NetworkProblems, true, 'hardcore-recorded', true, false],
        'casual ticket with a casual unlock recorded' => [TicketResolution::NetworkProblems, false, 'casual-recorded', true, false],
        'a close reason that offers no request' => [TicketResolution::WrongRom, false, null, true, false],
        'viewer is somebody other than the reporter' => [TicketResolution::NetworkProblems, false, null, false, false],
    ]);

    it('given a hardcore ticket and a casual unlock from a client that cannot award hardcore unlocks, does not show the manual unlock CTA', function () {
        // ARRANGE
        EmulatorUserAgent::create([
            'emulator_id' => Emulator::create(['name' => 'Test Client'])->id,
            'client' => 'MyClient',
            'minimum_allowed_version' => '1.2',
            'minimum_hardcore_version' => '1.5',
        ]);

        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->closed()->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
            'resolution' => TicketResolution::NetworkProblems,
            'hardcore' => true,
        ]);

        $restrictedSession = PlayerSession::factory()->create([
            'user_id' => $reporter->id,
            'game_id' => $game->id,
            'user_agent' => 'MyClient/1.2',
        ]);
        PlayerAchievement::factory()->create([
            'user_id' => $reporter->id,
            'achievement_id' => $achievement->id,
            'unlocked_at' => now()->subHour(),
            'unlocked_hardcore_at' => null,
            'player_session_id' => $restrictedSession->id,
        ]);

        actingAs($reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->where('shouldOfferManualUnlock', false));
    });
});

describe('Reporter Activity Props', function () {
    it('given a viewer who may see player history and a reporter with no recorded activity, defers the activity with the ticket creation event', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id, 'title' => 'Test Achievement']);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
            'created_at' => Carbon::parse('2024-04-01 00:00:00'),
        ]);

        $viewer = User::factory()->create();
        $viewer->assignRole(Role::DEVELOPER);
        actingAs($viewer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('hasReporterHistoryAccess', true)
            ->missing('reporterActivity')
            ->loadDeferredProps(fn (Assert $deferredPage) => $deferredPage
                ->has('reporterActivity.sessions', 1)
                ->where('reporterActivity.sessions.0.type', 'ticket-created')
                ->where('reporterActivity.sessions.0.events.0.type', 'ticket-created')
                ->where('reporterActivity.sessions.0.events.0.when', '2024-04-01T00:00:00+00:00')
            )
        );
    });

    it('given a viewer who may not see player history, sends no activity even though the reporter played the game', function () {
        // ARRANGE
        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
        ]);
        PlayerGame::factory()->create(['user_id' => $reporter->id, 'game_id' => $game->id]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('hasReporterHistoryAccess', false)
            ->missing('reporterActivity')
            ->missing('deferredProps')
        );
    });
});

describe('Signal Props', function () {
    it('given a developer viewing an open ticket without recent unlocks, exposes signal data', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => createTicketShowPageGame()->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => User::factory()->create()->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);
        PlayerSession::factory()->count(5)->create([
            'user_id' => fn () => User::factory()->create()->id,
            'game_id' => $achievement->game_id,
            'rich_presence_updated_at' => Carbon::parse('2026-05-25 12:00:00'),
        ]);

        $viewer = User::factory()->create();
        $viewer->assignRole(Role::DEVELOPER);
        actingAs($viewer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('ticket.signals.verdict', 'probably-defect')
            ->where('ticket.signals.kinds', ['no-recent-unlocks'])
            ->where('ticket.signals.unlockCount', 0)
        );
    });

    it('given a viewer without a developer role, does not expose signal data', function () {
        // ARRANGE
        $achievement = Achievement::factory()->promoted()->create(['game_id' => createTicketShowPageGame()->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => User::factory()->create()->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->missing('ticket.signals'));
    });

    it('given a newer accuracy result with too few tickets, returns the newest one with enough tickets', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);
        $achievement = Achievement::factory()->promoted()->create(['game_id' => createTicketShowPageGame()->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => User::factory()->create()->id,
            'created_at' => Carbon::parse('2026-06-01 12:00:00'),
        ]);
        PlayerSession::factory()->count(5)->create([
            'user_id' => fn () => User::factory()->create()->id,
            'game_id' => $achievement->game_id,
            'rich_presence_updated_at' => Carbon::parse('2026-05-25 12:00:00'),
        ]);
        TicketVerdictAccuracyResult::factory()->create([
            'verdict' => TicketSignalVerdict::ProbablyDefect,
            'ticket_count' => 1950,
            'correct_count' => 1600,
        ]);
        TicketVerdictAccuracyResult::factory()->create([
            'verdict' => TicketSignalVerdict::ProbablyDefect,
            'ticket_count' => 80,
            'correct_count' => 70,
        ]);

        $viewer = User::factory()->create();
        $viewer->assignRole(Role::DEVELOPER);
        actingAs($viewer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('ticket.signals.verdict', 'probably-defect')
            ->where('ticket.signals.accuracy', ['ticketCount' => 1950, 'correctCount' => 1600])
        );
    });
});

describe('Comment Props', function () {
    it('given a ticket with comments, includes the data as props', function () {
        // ARRANGE
        $reporter = User::factory()->create();
        $commenter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
            'body' => "It never unlocks.\nI tried twice.",
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $commenter->id,
            'body' => 'Second comment.',
            'created_at' => Carbon::parse('2024-05-02 00:00:00'),
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => $commenter->id,
            'body' => 'First comment.',
            'created_at' => Carbon::parse('2024-05-01 00:00:00'),
        ]);

        actingAs($reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('reportBody', "It never unlocks.\nI tried twice.")
            ->has('comments', 2)
            ->where('comments.0.payload', 'First comment.')
            ->where('comments.1.payload', 'Second comment.')
            ->where('can.createTicketComments', true)
        );
    });

    it('given the user is muted, they cannot comment on the ticket', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
        ]);

        actingAs(User::factory()->create(['muted_until' => now()->addWeek()]));

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->where('can.createTicketComments', false));
    });

    it('given a comment that was posted by a now-banned user, a regular viewer can still see it', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => User::factory()->create(['banned_at' => now()])->id,
            'body' => 'The save state is attached.',
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('comments', 1)
            ->where('comments.0.payload', 'The save state is attached.')
        );
    });

    it('given a comment that was posted by a soft deleted user, does not crash', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => User::factory()->create([
                'display_name' => 'BenGhazi',
                'deleted_at' => now(),
            ])->id,
            'body' => 'I can confirm this one.',
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('comments', 1)
            ->where('comments.0.user.displayName', 'BenGhazi')
            ->whereNot('comments.0.user.deletedAt', null)
        );
    });

    it('given a ticket whose state at some point was changed, includes the changelog entry and hides associated legacy Server comments', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->create([
            'assignee_id' => User::factory()->create()->id,
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => User::factory()->create()->id,
            'body' => 'Which ROM did you use?',
        ]);

        actingAs(User::factory()->create(['display_name' => 'Scott']));
        $ticket->state = TicketState::Closed;
        $ticket->resolution = TicketResolution::WrongRom;
        $ticket->save();

        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => User::factory()->create(['id' => Comment::SYSTEM_USER_ID])->id,
            'body' => 'Ticket closed by Scott. Reason: "Wrong ROM".',
            'created_at' => now(),
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('comments', 1)
            ->where('comments.0.payload', 'Which ROM did you use?')
            ->has('changelog', 1)
            ->where('changelog.0.type', 'closed')
            ->where('changelog.0.resolution', 'wrong_rom')
            ->where('changelog.0.user.displayName', 'Scott')
        );
    });
});

describe('Ticket Action Props', function () {
    it('given a developer on an open ticket, requesting information, resolving, demoting, and every close reason are all allowed', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        actingAs($developer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('allowedTicketActions', [
                'closed-mistaken',
                'resolved',
                'demoted',
                'not-enough-info',
                'wrong-rom',
                'network',
                'unable-to-reproduce',
                'unable-to-debug',
                'already-fixed',
                'emulator-problem',
                'covered-by-another-ticket',
                'closed-other',
                'request',
            ])
        );
    });

    it('given a developer on a quarantined ticket, allows only approving and the close reasons', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->quarantined()->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        actingAs($developer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('allowedTicketActions', [
                'closed-mistaken',
                'not-enough-info',
                'wrong-rom',
                'network',
                'unable-to-reproduce',
                'unable-to-debug',
                'already-fixed',
                'emulator-problem',
                'covered-by-another-ticket',
                'closed-other',
                'reopen',
            ])
        );
    });

    it('given a developer on a resolved ticket, allows only reopening', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->resolved()->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => User::factory()->create()->id,
            'resolution' => TicketResolution::Fixed,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);
        actingAs($developer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('allowedTicketActions', ['reopen'])
        );
    });

    it('given the reporter views their Request ticket, allows only closing as a mistaken report', function () {
        // ARRANGE
        $reporter = User::factory()->create();
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->request()->create([
            'assignee_id' => User::factory()->create()->id,
            'reporter_id' => $reporter->id,
        ]);

        actingAs($reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('allowedTicketActions', ['closed-mistaken'])
        );
    });

});

describe('Attachment Props', function () {
    it('given an unrelated user, returns no attachments uploaded by other users', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);
        Attachment::factory()->forTicket($ticket)->create();

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('attachments', 0)
        );
    });

    it('given a non-reporter who uploaded an attachment, includes only their uploaded attachment', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);
        Attachment::factory()->forTicket($ticket)->create();

        $otherUser = User::factory()->create();
        $ownAttachment = Attachment::factory()->forTicket($ticket)->create(['user_id' => $otherUser->id]);

        actingAs($otherUser);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('attachments', 1)
            ->where('attachments.0.id', $ownAttachment->id)
            ->where('attachments.0.canDelete', true)
        );
    });

    it('given an authorized viewer, includes all ticket attachments with emulator metadata', function (string $viewerType) {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $reporter = User::factory()->create();
        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);

        $emulator = Emulator::factory()->create(['name' => 'RetroArch']);
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'emulator_id' => $emulator->id,
            'emulator_version' => '1.19.1',
            'emulator_core' => 'genesis_plus_gx',
        ]);
        $saveState = Attachment::factory()->forTicket($ticket)->create([
            'kind' => AttachmentKind::SaveState,
            'file_name' => 'Sonic 2.state3',
            'size_bytes' => 517120,
            'created_at' => Carbon::parse('2026-11-20 08:30:00'),
        ]);
        $batterySave = Attachment::factory()->forTicket($ticket)->create([
            'kind' => AttachmentKind::BatterySave,
            'file_name' => 'Sonic 2.srm',
            'size_bytes' => 8192,
        ]);
        Attachment::factory()->create(); // on a different ticket

        actingAs($viewerType === 'developer' ? $developer : $reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('attachments', 2)
            ->where('attachments.0.id', $saveState->id)
            ->where('attachments.0.kind', 'save_state')
            ->where('attachments.0.fileName', 'Sonic 2.state3')
            ->where('attachments.0.sizeBytes', 517120)
            ->where('attachments.0.uploader.displayName', $reporter->display_name)
            ->where('attachments.0.createdAt', Carbon::parse('2026-11-20 08:30:00')->toIso8601String())
            ->where('attachments.0.emulator.name', 'RetroArch')
            ->where('attachments.0.emulatorVersion', '1.19.1')
            ->where('attachments.0.emulatorCore', 'genesis_plus_gx')
            ->where('attachments.1.id', $batterySave->id)
            ->where('attachments.1.kind', 'battery_save')
        );
    })->with([
        'developer' => ['developer'],
        'reporter' => ['reporter'],
    ]);

    it('given the reporter can upload attachments, includes the permission and upload rules', function () {
        // ARRANGE
        config([
            'feature.ticket_attachments' => true,
            'attachments.max_file_size_bytes' => 157_286_400,
            'attachments.max_files_per_attachable' => 5,
            'attachments.upload_url_lifetime_minutes' => 15,
        ]);

        $reporter = User::factory()->create(['points_hardcore' => 500]);
        $emulator = Emulator::factory()->create(['id' => 12, 'can_debug_triggers' => true]); // not a .rap-bearing emu
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'emulator_id' => $emulator->id,
        ]);

        actingAs($reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('can.createTicketAttachments', true)
            ->where('attachmentRules.maxFileSizeBytes', 157_286_400)
            ->where('attachmentRules.maxFiles', 5)
            ->where('attachmentRules.uploadUrlLifetimeMinutes', 15)
            ->where('attachmentRules.fileNamePatterns', AttachmentFileName::patterns())
            ->where('attachmentRules.batterySaveFileNamePatterns', AttachmentFileName::batterySavePatterns())
            ->where('attachmentRules.archiveFileNamePatterns', AttachmentFileName::archivePatterns())
            ->where('shouldAskForRapFile', false)
        );
    });

    it('given a ticket for an emulator that writes .sav save states, leaves .sav out of the battery save patterns', function (int $emulatorId) {
        // ARRANGE
        config(['feature.ticket_attachments' => true]);

        $reporter = User::factory()->create(['points_hardcore' => 500]);
        $emulator = Emulator::factory()->create(['id' => $emulatorId, 'can_debug_triggers' => true]);
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'emulator_id' => $emulator->id,
        ]);

        actingAs($reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('attachmentRules.batterySaveFileNamePatterns', fn ($patterns) => !collect($patterns)->contains('\.sav$'))
            ->where('attachmentRules.fileNamePatterns', AttachmentFileName::patterns())
        );
    })->with([
        'DuckStation' => [15],
        'Dolphin' => [18],
    ]);

    it('given a non-reporter who can upload attachments, caps maxFiles at 1', function () {
        // ARRANGE
        config([
            'feature.ticket_attachments' => true,
            'attachments.max_files_per_attachable' => 5,
        ]);

        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $emulator = Emulator::factory()->create(['can_debug_triggers' => true]);
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => User::factory()->create()->id,
            'emulator_id' => $emulator->id,
        ]);

        actingAs($otherUser);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('can.createTicketAttachments', true)
            ->where('attachmentRules.maxFiles', 1)
        );
    });

    it('given the ticket attachments feature flag is disabled, sets createTicketAttachments to false', function () {
        // ARRANGE
        config(['feature.ticket_attachments' => false]);

        $reporter = User::factory()->create(['points_hardcore' => 500]);
        $emulator = Emulator::factory()->create(['can_debug_triggers' => true]);
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $ticket = Ticket::factory()->forAchievement($achievement)->open()->create([
            'reporter_id' => $reporter->id,
            'emulator_id' => $emulator->id,
        ]);

        actingAs($reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('can.createTicketAttachments', false)
        );
    });
});

describe('Unlock Request Props', function () {
    it('given the reporter viewing their unlock request, includes the request in props', function () {
        // ARRANGE
        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create();
        $unlockRequest = Ticket::factory()->forAchievement($achievement)->unlockRequest()->create([
            'reporter_id' => $reporter->id,
            'body' => 'My proof.',
            'hardcore' => true,
        ]);

        actingAs($reporter);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $unlockRequest]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('ticket.id', $unlockRequest->id)
            ->where('ticket.type', TicketType::ManualUnlock->value)
            ->where('ticket.hardcore', true)
            ->where('reportBody', 'My proof.')
            ->where('isViewerReporter', true)
        );
    });

    it('given a developer who did not make the unlock request, responds with 403', function () {
        // ARRANGE
        seed(RolesTableSeeder::class);

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $unlockRequest = Ticket::factory()->forAchievement($achievement)->unlockRequest()->create([
            'reporter_id' => User::factory()->create()->id,
        ]);

        $developer = User::factory()->create();
        $developer->assignRole(Role::DEVELOPER);

        actingAs($developer);

        // ACT
        $response = get(route('ticket.show', ['ticket' => $unlockRequest]));

        // ASSERT
        $response->assertForbidden();
    });
});

describe('Auto-close Props', function () {
    it('given a ticket waiting on the reporter, sends the close date only when the reporter is able to reply', function (array $reporterAttributes, bool $hasCloseDate) {
        // ARRANGE
        $this->freezeTime();

        $game = createTicketShowPageGame();
        $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);
        $reporter = User::factory()->create($reporterAttributes);
        $ticket = Ticket::factory()->forAchievement($achievement)->request()->create([
            'reporter_id' => $reporter->id,
            'assignee_id' => User::factory()->create()->id,
        ]);
        Comment::factory()->create([
            'commentable_type' => CommentableType::Ticket,
            'commentable_id' => $ticket->id,
            'user_id' => User::factory()->create()->id,
            'body' => 'Can you share a save file?',
            'created_at' => now()->subDays(2),
        ]);

        actingAs(User::factory()->create());

        // ACT
        $response = get(route('ticket.show', ['ticket' => $ticket]));

        // ASSERT
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $hasCloseDate
            ? $page->where('autoCloseAt', now()->addDays(12)->toIso8601String())
            : $page->missing('autoCloseAt')
        );
    })->with([
        'reporter can reply' => [[], true],
        'reporter is muted' => [['muted_until' => now()->addMonth()], false],
    ]);
});
