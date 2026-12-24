<?php

declare(strict_types=1);

namespace Tests\Feature\Community\Actions;

use App\Community\Actions\AddUserDiscordRolesAction;
use App\Community\Actions\RemoveUserDiscordRolesAction;
use App\Community\Actions\SyncUserDiscordDeveloperRoleAction;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config([
        'services.discord.developer_roles' => [
            'developer' => '111',
            'developer-junior' => '222',
        ],
    ]);
});

it('swaps the Discord developer role when a user is promoted', function () {
    // ARRANGE
    $user = User::factory()->create();

    // ASSERT
    $this->mock(RemoveUserDiscordRolesAction::class)
        ->shouldReceive('execute')->once()->with($user, ['222']);
    $this->mock(AddUserDiscordRolesAction::class)
        ->shouldReceive('execute')->once()->with($user, ['111']);

    // ACT
    (new SyncUserDiscordDeveloperRoleAction())->execute($user, 'developer');
});

it('removes both Discord developer roles when a user loses their developer role', function () {
    // ARRANGE
    $user = User::factory()->create();

    // ASSERT
    $this->mock(RemoveUserDiscordRolesAction::class)
        ->shouldReceive('execute')->once()->with($user, ['111', '222']);
    $this->mock(AddUserDiscordRolesAction::class)
        ->shouldNotReceive('execute');

    // ACT
    (new SyncUserDiscordDeveloperRoleAction())->execute($user, null);
});

it('does not give a Discord developer role back to a muted user', function () {
    // ARRANGE
    $user = User::factory()->create(['muted_until' => now()->addDay()]);

    // ASSERT
    $this->mock(RemoveUserDiscordRolesAction::class)
        ->shouldReceive('execute')->once();
    $this->mock(AddUserDiscordRolesAction::class)
        ->shouldNotReceive('execute');

    // ACT
    (new SyncUserDiscordDeveloperRoleAction())->execute($user, 'developer');
});

it('does not give a Discord developer role back to a banned user', function () {
    // ARRANGE
    $user = User::factory()->create(['banned_at' => now()]);

    // ASSERT
    $this->mock(RemoveUserDiscordRolesAction::class)
        ->shouldReceive('execute')->once();
    $this->mock(AddUserDiscordRolesAction::class)
        ->shouldNotReceive('execute');

    // ACT
    (new SyncUserDiscordDeveloperRoleAction())->execute($user, 'developer');
});

it('does nothing when the Discord developer role IDs are not configured', function () {
    // ARRANGE
    config(['services.discord.developer_roles' => ['developer' => null, 'developer-junior' => null]]);
    $user = User::factory()->create();

    // ASSERT
    $this->mock(RemoveUserDiscordRolesAction::class)->shouldNotReceive('execute');
    $this->mock(AddUserDiscordRolesAction::class)->shouldNotReceive('execute');

    // ACT
    (new SyncUserDiscordDeveloperRoleAction())->execute($user, 'developer');
});
