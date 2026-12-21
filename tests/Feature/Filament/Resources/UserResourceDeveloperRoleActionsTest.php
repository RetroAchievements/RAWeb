<?php

declare(strict_types=1);

use App\Enums\Permissions;
use App\Filament\Resources\UserResource\Pages\Roles;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function createUserWithRolesForDevRoleActionTest(string ...$roles): User
{
    foreach ($roles as $role) {
        Role::query()->firstOrCreate(['name' => $role, 'guard_name' => 'web'], ['display' => 1]);
    }

    $user = User::factory()->create();
    if (!empty($roles)) {
        $user->assignRole($roles);
    }

    return $user;
}

function findRoleForDevRoleActionTest(string $name): Role
{
    return Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['display' => 1]);
}

it('lets code reviewers make a user a junior developer', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleActionTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $user = createUserWithRolesForDevRoleActionTest();
    $juniorDeveloperRole = findRoleForDevRoleActionTest(Role::DEVELOPER_JUNIOR);

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Roles::class, ['record' => $user->username])
        ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $juniorDeveloperRole->id]);

    // ASSERT
    $user->refresh();
    expect($user->hasRole(Role::DEVELOPER_JUNIOR))->toBeTrue();
    expect((int) $user->getAttribute('Permissions'))->toBe(Permissions::JuniorDeveloper);
});

it('lets code reviewers promote a junior developer to developer', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleActionTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $juniorDeveloper = createUserWithRolesForDevRoleActionTest(Role::DEVELOPER_JUNIOR);
    $developerRole = findRoleForDevRoleActionTest(Role::DEVELOPER);

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Roles::class, ['record' => $juniorDeveloper->username])
        ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $developerRole->id]);

    // ASSERT
    $juniorDeveloper->refresh();
    expect($juniorDeveloper->hasRole(Role::DEVELOPER))->toBeTrue();
    expect($juniorDeveloper->hasRole(Role::DEVELOPER_JUNIOR))->toBeFalse();
    expect((int) $juniorDeveloper->getAttribute('Permissions'))->toBe(Permissions::Developer);
});

it('lets code reviewers demote a developer to junior developer', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleActionTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $developer = createUserWithRolesForDevRoleActionTest(Role::DEVELOPER);
    $juniorDeveloperRole = findRoleForDevRoleActionTest(Role::DEVELOPER_JUNIOR);

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Roles::class, ['record' => $developer->username])
        ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $juniorDeveloperRole->id]);

    // ASSERT
    $developer->refresh();
    expect($developer->hasRole(Role::DEVELOPER_JUNIOR))->toBeTrue();
    expect($developer->hasRole(Role::DEVELOPER))->toBeFalse();
    expect((int) $developer->getAttribute('Permissions'))->toBe(Permissions::JuniorDeveloper);
});

it('lets code reviewers remove the developer role', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleActionTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $developer = createUserWithRolesForDevRoleActionTest(Role::DEVELOPER);
    $developerRole = findRoleForDevRoleActionTest(Role::DEVELOPER);

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Roles::class, ['record' => $developer->username])
        ->callAction(TestAction::make(DetachAction::class)->table($developerRole));

    // ASSERT
    $developer->refresh();
    expect($developer->hasRole(Role::DEVELOPER))->toBeFalse();
    expect((int) $developer->getAttribute('Permissions'))->toBe(Permissions::Registered);
});
