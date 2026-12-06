<?php

declare(strict_types=1);

use App\Community\Enums\TicketResolution;
use App\Community\Enums\TicketSignal;
use App\Community\Enums\TicketSignalVerdict;
use App\Models\Achievement;
use App\Models\Game;
use App\Models\GameHash;
use App\Models\PlayerAchievement;
use App\Models\PlayerSession;
use App\Models\System;
use App\Models\Ticket;
use App\Models\Trigger;
use App\Models\User;
use App\Platform\Actions\BuildTicketSignalsAction;
use App\Platform\Data\TicketSignalsData;
use App\Platform\Enums\TriggerableType;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    // Freeze time one day after the test report date so tickets do not trip the 30-day age cutoff.
    $this->travelTo(Carbon::parse('2026-06-02 12:00:00'));
});

function createSignalsGame(): Game
{
    return Game::factory()->create(['system_id' => System::factory()->create()->id]);
}

function seedSignalsUnlocks(Achievement $achievement, int $count, Carbon $unlockedAt): void
{
    PlayerAchievement::insert(User::factory()->count($count)->create()->map(fn (User $user) => [
        'user_id' => $user->id,
        'achievement_id' => $achievement->id,
        'unlocked_at' => $unlockedAt,
    ])->all());
}

function seedSignalsPlayers(int $gameId, int $count, Carbon $playedAt): void
{
    foreach (User::factory()->count($count)->create() as $user) {
        PlayerSession::factory()->create([
            'user_id' => $user->id,
            'game_id' => $gameId,
            'rich_presence_updated_at' => $playedAt,
        ]);
    }
}

function seedReporterFinishedTickets(
    int $reporterId,
    int $fixedCount,
    int $unfixedCount,
    Carbon $resolvedAt,
    TicketResolution $fixedResolution = TicketResolution::Fixed,
): void {
    $achievement = Achievement::factory()->create(['game_id' => createSignalsGame()->id]);
    $resolutionCounts = [
        [$fixedResolution, $fixedCount],
        [TicketResolution::MistakenReport, $unfixedCount],
    ];
    foreach ($resolutionCounts as [$resolution, $count]) {
        Ticket::factory()->count($count)->forAchievement($achievement)->create([
            'reporter_id' => $reporterId,
            'state' => $resolution->finishedState(),
            'resolution' => $resolution,
            'created_at' => $resolvedAt->copy()->subDays(2),
            'resolved_at' => $resolvedAt,
        ]);
    }
}

/**
 * @param 'same-logic'|'newer-logic'|'older-logic'|'unknown-logic'|'hardcore-later'|'manual'|'before-report'|null $reporterUnlock
 */
function createSignalsTicket(
    int $unlocksBeforeReport,
    ?string $reporterUnlock = null,
    bool $isTicketLinkedToTrigger = true,
    bool $isPublished = true,
    int $otherPlayers = 5,
    int $logicDaysBeforeReport = 40,
): Ticket {
    $reportedAt = Carbon::parse('2026-06-01 12:00:00');
    $achievement = Achievement::factory()->promoted()->create([
        'game_id' => createSignalsGame()->id,
        'is_promoted' => $isPublished,
    ]);
    $reportTrigger = Trigger::factory()->create([
        'triggerable_type' => TriggerableType::Achievement,
        'triggerable_id' => $achievement->id,
        'version' => 2,
        'created_at' => $reportedAt->copy()->subDays($logicDaysBeforeReport),
    ]);
    $reporter = User::factory()->create();
    $ticket = Ticket::factory()->forAchievement($achievement)->create([
        'reporter_id' => $reporter->id,
        'trigger_id' => $isTicketLinkedToTrigger ? $reportTrigger->id : null,
        'created_at' => $reportedAt,
    ]);
    seedSignalsUnlocks($achievement, $unlocksBeforeReport, $reportedAt->copy()->subDays(5));
    seedSignalsPlayers($achievement->game_id, $otherPlayers, $reportedAt->copy()->subDays(3));

    if ($reporterUnlock === null) {
        return $ticket;
    }

    $unlockTriggerId = match ($reporterUnlock) {
        'unknown-logic' => null,
        'newer-logic' => Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 3,
            'created_at' => $reportedAt->copy()->addDays(3),
        ])->id,
        'older-logic' => Trigger::factory()->create([
            'triggerable_type' => TriggerableType::Achievement,
            'triggerable_id' => $achievement->id,
            'version' => 1,
            'created_at' => $reportedAt->copy()->subDays(60),
        ])->id,
        default => $reportTrigger->id,
    };
    PlayerAchievement::factory()->create([
        'user_id' => $reporter->id,
        'achievement_id' => $achievement->id,
        'trigger_id' => $unlockTriggerId,
        'unlocker_id' => $reporterUnlock === 'manual' ? User::factory()->create()->id : null,
        'unlocked_at' => in_array($reporterUnlock, ['before-report', 'hardcore-later'], true)
            ? $reportedAt->copy()->subDays(2)
            : $reportedAt->copy()->addWeek(),
        'unlocked_hardcore_at' => $reporterUnlock === 'hardcore-later' ? $reportedAt->copy()->addWeek() : null,
    ]);

    return $ticket;
}

/**
 * @return array<int, TicketSignalsData|null>
 */
function buildSignals(Ticket ...$tickets): array
{
    $ids = array_map(fn (Ticket $ticket) => $ticket->id, $tickets);

    return (new BuildTicketSignalsAction())->execute(Ticket::with('ticketable')->whereKey($ids)->get());
}

it('settles the verdict from the unlock count together with the reporter unlock', function (
    int $unlocksBeforeReport,
    ?string $reporterUnlock,
    ?TicketSignalVerdict $expectedVerdict,
    array $expectedKinds,
) {
    // ARRANGE
    $ticket = createSignalsTicket($unlocksBeforeReport, $reporterUnlock);

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals?->verdict)->toEqual($expectedVerdict);
    expect($signals?->kinds ?? [])->toEqual($expectedKinds);
})->with([
    'exactly 50 unlocks' => [50, null, TicketSignalVerdict::ProbablyNotDefect, [TicketSignal::ManyRecentUnlocks]],
    'just under 50 unlocks' => [49, null, null, []],
    'zero unlocks' => [0, null, TicketSignalVerdict::ProbablyDefect, [TicketSignal::NoRecentUnlocks]],
    'reporter earned it later on unchanged logic' => [5, 'same-logic', null, []],
    'reporter earned it later on newer logic' => [5, 'newer-logic', TicketSignalVerdict::ProbablyDefect, [TicketSignal::EarnedAfterLogicChange]],
    'reporter earned it later on unknown logic' => [5, 'unknown-logic', null, []],
    'reporter earned it later on older logic' => [5, 'older-logic', null, []],
    'reporter unlocked casual before the report and hardcore after' => [5, 'hardcore-later', null, []],
    '50 unlocks with a later unlock on unknown logic' => [50, 'unknown-logic', TicketSignalVerdict::ProbablyNotDefect, [TicketSignal::ManyRecentUnlocks, TicketSignal::EarnedAfterReport]],
    '50 unlocks with a later unlock on unchanged logic' => [50, 'same-logic', TicketSignalVerdict::ProbablyNotDefect, [TicketSignal::ManyRecentUnlocks, TicketSignal::EarnedWithSameLogic]],
    'zero unlocks with a later unlock on unchanged logic' => [0, 'same-logic', null, []],
    'zero unlocks with a later unlock on unknown logic' => [0, 'unknown-logic', null, []],
]);

it('given a logic change 40 days before the report, counts unlocks only from that point and exposes the evidence', function () {
    // ARRANGE
    $ticket = createSignalsTicket(50, 'unknown-logic');
    seedSignalsUnlocks(Achievement::findOrFail($ticket->ticketable_id), 30, Carbon::parse('2026-04-01 12:00:00'));

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals->unlockCount)->toEqual(50);
    expect($signals->windowStartedAt->toDateTimeString())->toEqual('2026-04-22 12:00:00');
    expect($signals->hasRecentLogicChange)->toBeTrue();
    expect($signals->reporterEarnedAt->toDateTimeString())->toEqual('2026-06-08 12:00:00');
});

it('given no logic change within the 90 days before the report, the window falls back to the 90-day cap', function () {
    // ARRANGE
    $achievement = Achievement::factory()->promoted()->create(['game_id' => createSignalsGame()->id]);
    $reportedAt = Carbon::parse('2026-06-01 12:00:00');
    Trigger::factory()->create([
        'triggerable_type' => TriggerableType::Achievement,
        'triggerable_id' => $achievement->id,
        'created_at' => $reportedAt->copy()->subDays(200),
    ]);
    $ticket = Ticket::factory()->forAchievement($achievement)->create([
        'reporter_id' => User::factory()->create()->id,
        'created_at' => $reportedAt,
    ]);
    seedSignalsUnlocks($achievement, 1, $reportedAt->copy()->subDays(91));
    seedSignalsPlayers($achievement->game_id, 5, $reportedAt->copy()->subDays(10));

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals->kinds)->toEqual([TicketSignal::NoRecentUnlocks]);
    expect($signals->windowStartedAt->toDateTimeString())->toEqual('2026-03-03 12:00:00');
    expect($signals->hasRecentLogicChange)->toBeFalse();
});

it('given fewer than 5 other players on the game in the window, zero unlocks does not receive a verdict', function () {
    // ARRANGE
    $ticket = createSignalsTicket(0, otherPlayers: 4);
    PlayerSession::factory()->create([
        'user_id' => $ticket->reporter_id,
        'game_id' => Achievement::findOrFail($ticket->ticketable_id)->game_id,
        'rich_presence_updated_at' => Carbon::parse('2026-05-29 12:00:00'),
    ]);

    // ACT
    $result = buildSignals($ticket);

    // ASSERT
    expect($result)->toEqual([$ticket->id => null]);
});

it('given new or freshly edited logic, hides "probably not a bug" but keeps "probably a real bug"', function (
    int $unlocksBeforeReport,
    int $logicDaysBeforeReport,
    ?int $setPublishedDaysBeforeReport,
    ?TicketSignalVerdict $expectedVerdict,
) {
    // ARRANGE
    $ticket = createSignalsTicket($unlocksBeforeReport, logicDaysBeforeReport: $logicDaysBeforeReport);
    Achievement::findOrFail($ticket->ticketable_id)->achievementSet->update([
        'achievements_first_published_at' => $setPublishedDaysBeforeReport === null
            ? null
            : Carbon::parse('2026-06-01 12:00:00')->subDays($setPublishedDaysBeforeReport),
    ]);

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals?->verdict)->toEqual($expectedVerdict);
})->with([
    'set published 29 days before the report' => [50, 40, 29, null],
    'set published 30 days before the report' => [50, 40, 30, TicketSignalVerdict::ProbablyNotDefect],
    'logic edited 29 days before the report' => [50, 29, null, null],
    'logic edited 30 days before the report' => [50, 30, null, TicketSignalVerdict::ProbablyNotDefect],
    'zero unlocks on a set published 10 days before the report' => [0, 40, 10, TicketSignalVerdict::ProbablyDefect],
]);

it('given a ticket with no linked logic version, measures the reporter unlock against the version live at report time', function () {
    // ARRANGE
    $ticket = createSignalsTicket(50, 'same-logic', isTicketLinkedToTrigger: false);

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals->kinds)->toEqual([TicketSignal::ManyRecentUnlocks, TicketSignal::EarnedWithSameLogic]);
});

it('given reporter unlocks that are manual or predate the report, ignores them', function () {
    // ARRANGE
    $inPlay = createSignalsTicket(50, 'same-logic');
    $manual = createSignalsTicket(50, 'manual');
    $beforeReport = createSignalsTicket(50, 'before-report');

    // ACT
    $result = buildSignals($inPlay, $manual, $beforeReport);

    // ASSERT
    expect($result)->toHaveCount(3);
    expect($result[$inPlay->id]->kinds)->toEqual([TicketSignal::ManyRecentUnlocks, TicketSignal::EarnedWithSameLogic]);
    expect($result[$manual->id]->kinds)->toEqual([TicketSignal::ManyRecentUnlocks]);
    expect($result[$beforeReport->id]->kinds)->toEqual([TicketSignal::ManyRecentUnlocks]);
});

it('given many recent unlocks, hides "probably not a bug" when none came from the reporter hash', function () {
    // ARRANGE
    $createTicketWithHashedUnlocks = function (int $reportedHashUnlocks, string $reportedHashName = 'Example (USA)'): Ticket {
        $ticket = createSignalsTicket(0);
        $achievement = Achievement::findOrFail($ticket->ticketable_id);
        $reportedHash = GameHash::factory()->create(['game_id' => $achievement->game_id, 'name' => $reportedHashName]);
        $otherHash = GameHash::factory()->create(['game_id' => $achievement->game_id]);
        $ticket->game_hash_id = $reportedHash->id;
        $ticket->save();

        foreach (User::factory()->count(50)->create() as $index => $player) {
            $gameHash = $index < $reportedHashUnlocks ? $reportedHash : $otherHash;
            PlayerAchievement::factory()->create([
                'user_id' => $player->id,
                'achievement_id' => $achievement->id,
                'player_session_id' => PlayerSession::factory()->create(['user_id' => $player->id, 'game_id' => $achievement->game_id, 'game_hash_id' => $gameHash->id])->id,
                'unlocked_at' => Carbon::parse('2026-05-27 12:00:00'),
            ]);
        }

        return $ticket;
    };
    $noneOnReporterHash = $createTicketWithHashedUnlocks(0);
    $oneOnReporterHash = $createTicketWithHashedUnlocks(1);
    $multiDiscReporterHash = $createTicketWithHashedUnlocks(0, 'Example (USA) (Disc 2)');

    // ACT
    $result = buildSignals($noneOnReporterHash, $oneOnReporterHash, $multiDiscReporterHash);

    // ASSERT
    expect($result[$noneOnReporterHash->id])->toBeNull();
    expect($result[$oneOnReporterHash->id]->verdict)->toEqual(TicketSignalVerdict::ProbablyNotDefect);
    expect($result[$multiDiscReporterHash->id]->verdict)->toEqual(TicketSignalVerdict::ProbablyNotDefect);
});

it('given a reporter with at least half of their prior tickets fixed, hides "probably not a bug" but keeps "probably a real bug"', function (
    int $unlocksBeforeReport,
    int $fixedBeforeReport,
    int $unfixedBeforeReport,
    int $fixedAfterReport,
    ?TicketSignalVerdict $expectedVerdict,
    array $expectedKinds,
) {
    // ARRANGE
    $ticket = createSignalsTicket($unlocksBeforeReport);
    seedReporterFinishedTickets($ticket->reporter_id, $fixedBeforeReport, $unfixedBeforeReport, Carbon::parse('2026-05-01 12:00:00'));
    seedReporterFinishedTickets($ticket->reporter_id, $fixedAfterReport, 0, Carbon::parse('2026-06-01 18:00:00'));

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals?->verdict)->toEqual($expectedVerdict);
    expect($signals?->kinds ?? [])->toEqual($expectedKinds);
})->with([
    '3 of 5 fixed' => [50, 3, 2, 0, null, []],
    '3 of 6 fixed' => [50, 3, 3, 0, null, []],
    '2 of 5 fixed' => [50, 2, 3, 0, TicketSignalVerdict::ProbablyNotDefect, [TicketSignal::ManyRecentUnlocks, TicketSignal::ReporterTicketRecord]],
    '3 of 4 fixed' => [50, 3, 1, 0, TicketSignalVerdict::ProbablyNotDefect, [TicketSignal::ManyRecentUnlocks]],
    '3 of 4 fixed before the report and 1 fixed after' => [50, 3, 1, 1, TicketSignalVerdict::ProbablyNotDefect, [TicketSignal::ManyRecentUnlocks]],
    '3 of 5 fixed with zero unlocks' => [0, 3, 2, 0, TicketSignalVerdict::ProbablyDefect, [TicketSignal::NoRecentUnlocks, TicketSignal::ReporterTicketRecord]],
    '2 of 5 fixed with zero unlocks' => [0, 2, 3, 0, TicketSignalVerdict::ProbablyDefect, [TicketSignal::NoRecentUnlocks]],
]);

it('given prior tickets resolved as "already fixed", counts them toward the reporter fix rate', function () {
    // ARRANGE
    $ticket = createSignalsTicket(50);
    seedReporterFinishedTickets($ticket->reporter_id, 3, 2, Carbon::parse('2026-05-01 12:00:00'), TicketResolution::AlreadyFixed);

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals)->toBeNull();
});

it('given tickets from two reporters in one batch, gives each ticket its own reporter record', function () {
    // ARRANGE
    $firstTicket = createSignalsTicket(50);
    $secondTicket = createSignalsTicket(50);
    seedReporterFinishedTickets($firstTicket->reporter_id, 1, 6, Carbon::parse('2026-05-01 12:00:00'));
    seedReporterFinishedTickets($secondTicket->reporter_id, 2, 7, Carbon::parse('2026-05-01 12:00:00'));

    // ACT
    $result = buildSignals($firstTicket, $secondTicket);

    // ASSERT
    expect($result[$firstTicket->id]->reporterRecord->finishedCount)->toEqual(7);
    expect($result[$firstTicket->id]->reporterRecord->fixedCount)->toEqual(1);
    expect($result[$secondTicket->id]->reporterRecord->finishedCount)->toEqual(9);
    expect($result[$secondTicket->id]->reporterRecord->fixedCount)->toEqual(2);
});

it('given a ticket open for 30 days, hides "probably not a bug" but keeps "probably a real bug"', function (
    int $unlocksBeforeReport,
    int $daysOpen,
    ?TicketSignalVerdict $expectedVerdict,
) {
    // ARRANGE
    $ticket = createSignalsTicket($unlocksBeforeReport);
    $this->travelTo(Carbon::parse('2026-06-01 12:00:00')->addDays($daysOpen));

    // ACT
    $signals = buildSignals($ticket)[$ticket->id];

    // ASSERT
    expect($signals?->verdict)->toEqual($expectedVerdict);
})->with([
    'open 29 days' => [50, 29, TicketSignalVerdict::ProbablyNotDefect],
    'open 30 days' => [50, 30, null],
    'zero unlocks, open 30 days' => [0, 30, TicketSignalVerdict::ProbablyDefect],
]);
