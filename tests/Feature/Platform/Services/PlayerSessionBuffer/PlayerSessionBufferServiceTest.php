<?php

declare(strict_types=1);

use App\Models\Game;
use App\Models\PlayerGame;
use App\Models\PlayerSession;
use App\Models\System;
use App\Models\User;
use App\Platform\Actions\RecordPlayerSessionHeartbeatAction;
use App\Platform\Events\PlayerSessionHeartbeat;
use App\Platform\Events\PlayerSessionResumed;
use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferService;
use App\Platform\Services\PlayerSessionBuffer\PlayerSessionBufferWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class);

describe('RecordPlayerSessionHeartbeatAction without active Redis buffer', function () {
    it('given the cache driver is not redis, dispatches PlayerSessionHeartbeat without touching Redis', function () {
        // ARRANGE
        config(['cache.default' => 'array', 'feature.player_session_buffer' => true]);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create();

        Event::fake([PlayerSessionHeartbeat::class, PlayerSessionResumed::class]);
        Redis::shouldReceive('eval')->never();

        // ACT
        app(RecordPlayerSessionHeartbeatAction::class)->execute($user, $game, 'Stage 1', null);

        // ASSERT
        Event::assertDispatched(PlayerSessionHeartbeat::class);
        Event::assertNotDispatched(PlayerSessionResumed::class);
    });
});

describe('PlayerSessionBufferService flush recovery', function () {
    it('given a chunk DB write fails, restores pending members to Redis', function () {
        // ARRANGE
        $now = Carbon::parse('2026-12-03 15:00:00');
        Carbon::setTestNow($now);

        config(['cache.default' => 'redis', 'feature.player_session_buffer' => true]);

        $system = System::factory()->create();
        $game = Game::factory()->create(['system_id' => $system->id]);
        $user = User::factory()->create();
        $playerGame = PlayerGame::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);
        $session = PlayerSession::factory()->create(['user_id' => $user->id, 'game_id' => $game->id]);

        $pendingMember = "{$user->id}:{$game->id}";

        Redis::shouldReceive('transaction')
            ->once()
            ->andReturn([[$pendingMember], 1]);

        Redis::shouldReceive('pipeline')
            ->once()
            ->andReturn([[
                'session_id' => (string) $session->id,
                'user_id' => (string) $user->id,
                'game_id' => (string) $game->id,
                'player_game_id' => (string) $playerGame->id,
                'game_hash_id' => '0',
                'user_agent_hash' => sha1('RetroArch/1.19'),
                'created_at' => (string) $now->clone()->subMinutes(5)->timestamp,
                'duration' => '5',
                'last_heartbeat_at' => (string) $now->timestamp,
                'rich_presence' => 'Stage 2',
                'achievement_set_ids' => '',
            ]]);

        Redis::shouldReceive('sadd')
            ->once()
            ->with('player-session-buffer:pending', $pendingMember)
            ->andReturn(1);

        /** @var PlayerSessionBufferWriter&Mockery\MockInterface $failingWriter */
        $failingWriter = Mockery::mock(PlayerSessionBufferWriter::class);
        $failingWriter->shouldReceive('flushChunk')
            ->once()
            ->andThrow(new RuntimeException('Transient database error'));

        $service = new PlayerSessionBufferService($failingWriter);

        // ASSERT
        expect(fn () => $service->flushToDatabase())->toThrow(RuntimeException::class, 'Transient database error');
    });
});
