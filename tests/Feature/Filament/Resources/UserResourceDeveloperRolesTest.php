<?php

declare(strict_types=1);

use App\Community\Actions\SyncUserDiscordDeveloperRoleAction;
use App\Enums\Permissions;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\Details;
use App\Filament\Resources\UserResource\Pages\Roles;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function createUserWithRolesForDevRoleTest(string ...$roles): User
{
    foreach ([...$roles, Role::DEVELOPER_JUNIOR, Role::DEVELOPER] as $role) {
        $roleConfig = collect(config('roles'))->firstWhere('name', $role);

        Role::query()->firstOrCreate(
            ['name' => $role, 'guard_name' => 'web'],
            ['display' => $roleConfig['display'] ?? 1],
        );
    }

    $user = User::factory()->create();
    if (!empty($roles)) {
        $user->assignRole($roles);
    }

    return $user;
}

function primaryDetailsAction(string $name): TestAction
{
    return TestAction::make($name)->schemaComponent('primary-details', 'infolist');
}

it('does not let code reviewers open the user list', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('index'));

    // ASSERT
    $response->assertForbidden();
});

it('lets code reviewers open user details', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $user = createUserWithRolesForDevRoleTest();

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('view', ['record' => $user]));

    // ASSERT
    $response->assertOk();
});

it('does not let code reviewers open the details of a banned user', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $bannedUser = User::factory()->create(['banned_at' => now()]);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('view', ['record' => $bannedUser]));

    // ASSERT
    $response->assertNotFound();
});

it('does not let code reviewers open the edit, roles, or audit log pages', function (string $page) {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $juniorDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER_JUNIOR);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl($page, ['record' => $juniorDeveloper]));

    // ASSERT
    $response->assertForbidden();
})->with(['edit', 'roles', 'audit-log']);

it('does not let code reviewers open their own edit page', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('edit', ['record' => $codeReviewer]));

    // ASSERT
    $response->assertForbidden();
});

it('hides the cheat investigator role from code reviewers', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $cheatInvestigator = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CHEAT_INVESTIGATOR);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('view', ['record' => $cheatInvestigator]));

    // ASSERT
    $response->assertOk();
    $response->assertSee($cheatInvestigator->display_name);
    $response->assertDontSee('Cheat Investigator');
});

it('does not show code reviewers links to pages they cannot open', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('view', ['record' => $codeReviewer]));

    // ASSERT
    $response->assertOk();
    $response->assertDontSee(UserResource::getUrl('edit', ['record' => $codeReviewer]));
    $response->assertDontSee(UserResource::getUrl('roles', ['record' => $codeReviewer]));
    $response->assertDontSee(UserResource::getUrl('audit-log', ['record' => $codeReviewer]));
});

it('given the user is a moderator, shows the cheat investigator role on the user details page', function () {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $cheatInvestigator = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CHEAT_INVESTIGATOR);

    // ACT
    $response = $this->actingAs($moderator)->get(UserResource::getUrl('view', ['record' => $cheatInvestigator]));

    // ASSERT
    $response->assertOk();
    $response->assertSee('Cheat Investigator');
});

it('given the user is a code reviewer, the policy allows only the grant ability that fits the user', function (?string $targetRole, bool $canGrant, bool $canPromote) {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $target = $targetRole === null ? createUserWithRolesForDevRoleTest() : createUserWithRolesForDevRoleTest($targetRole);

    // ASSERT
    expect($codeReviewer->can('grantJuniorDeveloper', $target))->toBe($canGrant);
    expect($codeReviewer->can('promoteToDeveloper', $target))->toBe($canPromote);
})->with([
    'registered user' => [null, true, false],
    'junior developer' => [Role::DEVELOPER_JUNIOR, false, true],
    'developer' => [Role::DEVELOPER, false, false],
]);

it('shows the button on the user details page', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $user = createUserWithRolesForDevRoleTest();

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('view', ['record' => $user]));

    // ASSERT
    $response->assertSee('Make Junior Developer');
    $response->assertDontSee('Promote to Developer');
});

it('given a muted, banned, or deleted user, the policy denies the junior developer grant', function (array $attributes) {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $target = User::factory()->create($attributes);

    // ASSERT
    expect($codeReviewer->can('grantJuniorDeveloper', $target))->toBeFalse();
})->with([
    'muted' => [['muted_until' => now()->addDay()]],
    'banned' => [['banned_at' => now()]],
    'deleted' => [['deleted_at' => now()]],
]);

it('given the user is a full developer, the policy denies both grant abilities', function () {
    // ARRANGE
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);
    $user = createUserWithRolesForDevRoleTest();
    $juniorDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER_JUNIOR);

    // ASSERT
    expect($developer->can('grantJuniorDeveloper', $user))->toBeFalse();
    expect($developer->can('promoteToDeveloper', $juniorDeveloper))->toBeFalse();
});

it('given the user is a moderator who is not a code reviewer, the policy denies both grant abilities', function () {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $user = createUserWithRolesForDevRoleTest();
    $juniorDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER_JUNIOR);

    // ASSERT
    expect($moderator->can('grantJuniorDeveloper', $user))->toBeFalse();
    expect($moderator->can('promoteToDeveloper', $juniorDeveloper))->toBeFalse();
});

it('lets code reviewers make a user a junior developer', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $user = createUserWithRolesForDevRoleTest();
    $this->mock(SyncUserDiscordDeveloperRoleAction::class)
        ->shouldReceive('execute')->once();

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Details::class, ['record' => $user->username])
        ->callAction(primaryDetailsAction('grant-junior-developer'));

    // ASSERT
    $user->refresh();
    expect($user->hasRole(Role::DEVELOPER_JUNIOR))->toBeTrue();
    expect((int) $user->getAttribute('Permissions'))->toBe(Permissions::JuniorDeveloper);
});

it('lets code reviewers promote a junior developer to developer', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $juniorDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER_JUNIOR);
    $this->mock(SyncUserDiscordDeveloperRoleAction::class)
        ->shouldReceive('execute')->once();

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Details::class, ['record' => $juniorDeveloper->username])
        ->callAction(primaryDetailsAction('promote-to-developer'))
        ->assertDontSee(__('permission.role.' . Role::DEVELOPER_JUNIOR));

    // ASSERT
    $juniorDeveloper->refresh();
    expect($juniorDeveloper->hasRole(Role::DEVELOPER))->toBeTrue();
    expect($juniorDeveloper->hasRole(Role::DEVELOPER_JUNIOR))->toBeFalse();
    expect((int) $juniorDeveloper->getAttribute('Permissions'))->toBe(Permissions::Developer);
});

it('given a moderator attaches the junior developer role to a developer on the Roles page, removes the developer and staff roles', function () {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::QUALITY_ASSURANCE);
    $developer->setAttribute('Permissions', Permissions::Developer)->saveQuietly();
    $juniorDeveloperRole = Role::query()->where('name', Role::DEVELOPER_JUNIOR)->firstOrFail();

    // ACT
    $this->actingAs($moderator);
    Livewire::test(Roles::class, ['record' => $developer->username])
        ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $juniorDeveloperRole->id]);

    // ASSERT
    $developer->refresh();
    expect($developer->roles->pluck('name')->all())->toEqual([Role::DEVELOPER_JUNIOR]);
    expect((int) $developer->getAttribute('Permissions'))->toBe(Permissions::JuniorDeveloper);
});

it('given a moderator attaches the developer role to a junior developer on the Roles page, removes the junior developer role', function () {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $juniorDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER_JUNIOR);
    $developerRole = Role::query()->where('name', Role::DEVELOPER)->firstOrFail();

    // ACT
    $this->actingAs($moderator);
    Livewire::test(Roles::class, ['record' => $juniorDeveloper->username])
        ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $developerRole->id]);

    // ASSERT
    $juniorDeveloper->refresh();
    expect($juniorDeveloper->roles->pluck('name')->all())->toEqual([Role::DEVELOPER]);
    expect((int) $juniorDeveloper->getAttribute('Permissions'))->toBe(Permissions::Developer);
});

it('given a moderator attaches a developer role to a banned user on the Roles page, keeps the legacy ban', function () {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $bannedUser = User::factory()->create(['banned_at' => now(), 'Permissions' => Permissions::Banned]);
    $juniorDeveloperRole = Role::query()->where('name', Role::DEVELOPER_JUNIOR)->firstOrFail();

    // ACT
    $this->actingAs($moderator);
    Livewire::test(Roles::class, ['record' => $bannedUser->username])
        ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $juniorDeveloperRole->id]);

    // ASSERT
    $bannedUser->refresh();
    expect($bannedUser->hasRole(Role::DEVELOPER_JUNIOR))->toBeTrue();
    expect((int) $bannedUser->getAttribute('Permissions'))->toBe(Permissions::Banned);
});

it('given a moderator removes the developer role from a banned developer on the Roles page, keeps the legacy ban', function () {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $bannedDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER);
    $bannedDeveloper->forceFill(['banned_at' => now(), 'Permissions' => Permissions::Banned])->saveQuietly();
    $developerRole = Role::query()->where('name', Role::DEVELOPER)->firstOrFail();

    // ACT
    $this->actingAs($moderator);
    Livewire::test(Roles::class, ['record' => $bannedDeveloper->username])
        ->callAction(TestAction::make(DetachAction::class)->table($developerRole));

    // ASSERT
    $bannedDeveloper->refresh();
    expect($bannedDeveloper->hasRole(Role::DEVELOPER))->toBeFalse();
    expect((int) $bannedDeveloper->getAttribute('Permissions'))->toBe(Permissions::Banned);
});

it('does not take moderation power away from a moderator', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $moderator->setAttribute('Permissions', Permissions::Moderator)->saveQuietly();

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Details::class, ['record' => $moderator->username])
        ->callAction(primaryDetailsAction('grant-junior-developer'));

    // ASSERT
    $moderator->refresh();
    expect($moderator->hasRole(Role::DEVELOPER_JUNIOR))->toBeTrue();
    expect((int) $moderator->getAttribute('Permissions'))->toBe(Permissions::Moderator);
});
