<?php

declare(strict_types=1);

use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\Roles;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function createUserWithRolesForDevRoleTest(string ...$roles): User
{
    foreach ($roles as $role) {
        Role::query()->firstOrCreate(
            ['name' => $role, 'guard_name' => 'web'],
            ['display' => 1],
        );
    }

    $user = User::factory()->create();
    if (!empty($roles)) {
        $user->assignRole($roles);
    }

    return $user;
}

function findRoleForDevRoleTest(string $name): Role
{
    return Role::query()->firstOrCreate(
        ['name' => $name, 'guard_name' => 'web'],
        ['display' => 1],
    );
}

// == management app access

it('lets code reviewers open the user list', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('index'));

    // ASSERT
    $response->assertOk();
});

it('does not let regular developers open the user list', function () {
    // ARRANGE
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);

    // ACT
    $response = $this->actingAs($developer)->get(UserResource::getUrl('index'));

    // ASSERT
    $response->assertForbidden();
});

it('lets code reviewers open the roles page of a junior developer', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $juniorDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER_JUNIOR);

    // ACT
    $response = $this->actingAs($codeReviewer)
        ->get(UserResource::getUrl('roles', ['record' => $juniorDeveloper]));

    // ASSERT
    $response->assertOk();
});

it('does not let code reviewers open the roles page of a moderator', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);

    // ACT
    $response = $this->actingAs($codeReviewer)
        ->get(UserResource::getUrl('roles', ['record' => $moderator]));

    // ASSERT
    $response->assertForbidden();
});

it('does not let code reviewers open a user audit log', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);

    // ACT
    $response = $this->actingAs($codeReviewer)
        ->get(UserResource::getUrl('audit-log', ['record' => $developer]));

    // ASSERT
    $response->assertForbidden();
});

it('does not let code reviewers edit user details', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);

    // ASSERT
    expect($codeReviewer->can('update', $developer))->toBeFalse();
});

it('does not let code reviewers open user details', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);

    // ACT
    $response = $this->actingAs($codeReviewer)
        ->get(UserResource::getUrl('view', ['record' => $developer]));

    // ASSERT
    $response->assertForbidden();
});

it('does not let code reviewers open their own edit page', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);

    // ACT
    $response = $this->actingAs($codeReviewer)
        ->get(UserResource::getUrl('edit', ['record' => $codeReviewer]));

    // ASSERT
    $response->assertForbidden();
});

it('lets code reviewers open the user list when a banned user is on it', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $bannedUser = User::factory()->create(['banned_at' => now()]);

    // ACT
    $response = $this->actingAs($codeReviewer)->get(UserResource::getUrl('index'));

    // ASSERT
    $response->assertOk();
    $response->assertSee($bannedUser->display_name);
});

it('still lets moderators open the user list, roles page, and audit log', function () {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);

    // ACT & ASSERT
    $this->actingAs($moderator)->get(UserResource::getUrl('index'))->assertOk();
    $this->actingAs($moderator)->get(UserResource::getUrl('roles', ['record' => $developer]))->assertOk();
    $this->actingAs($moderator)->get(UserResource::getUrl('audit-log', ['record' => $developer]))->assertOk();
});

// == hidden roles

it('hides the cheat investigator role from code reviewers', function (string $page) {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $cheatInvestigator = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CHEAT_INVESTIGATOR);

    // ACT
    $response = $this->actingAs($codeReviewer)
        ->get(UserResource::getUrl($page, $page === 'index' ? [] : ['record' => $cheatInvestigator]));

    // ASSERT
    $response->assertOk();
    $response->assertSee($cheatInvestigator->display_name);
    $response->assertDontSee('Cheat Investigator');
})->with(['index', 'roles']);

it('still shows the cheat investigator role to moderators', function (string $page) {
    // ARRANGE
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $cheatInvestigator = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CHEAT_INVESTIGATOR);

    // ACT
    $response = $this->actingAs($moderator)
        ->get(UserResource::getUrl($page, $page === 'index' ? [] : ['record' => $cheatInvestigator]));

    // ASSERT
    $response->assertOk();
    $response->assertSee('Cheat Investigator');
})->with(['index', 'view', 'roles']);

// == role policies

it('only lets code reviewers assign developer roles', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);

    // ASSERT
    expect($codeReviewer->assignableRoles->values()->all())
        ->toEqualCanonicalizing([Role::DEVELOPER_JUNIOR, Role::DEVELOPER]);
});

it('lets code reviewers give and take developer roles', function (string $targetRole, string $roleToChange) {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $target = $targetRole === 'none' ? createUserWithRolesForDevRoleTest() : createUserWithRolesForDevRoleTest($targetRole);
    $role = findRoleForDevRoleTest($roleToChange);

    // ASSERT
    expect($codeReviewer->can('updateRoles', $target))->toBeTrue();
    expect($codeReviewer->can('attachRole', [$target, $role]))->toBeTrue();
    expect($codeReviewer->can('detachRole', [$target, $role]))->toBeTrue();
})->with([
    'promote a registered user to jr dev' => ['none', Role::DEVELOPER_JUNIOR],
    'promote a jr dev to dev' => [Role::DEVELOPER_JUNIOR, Role::DEVELOPER],
    'demote a dev to jr dev' => [Role::DEVELOPER, Role::DEVELOPER_JUNIOR],
    'remove dev' => [Role::DEVELOPER, Role::DEVELOPER],
]);

it('does not let code reviewers give or take any other role', function (string $otherRole) {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);
    $role = findRoleForDevRoleTest($otherRole);

    // ASSERT
    expect($codeReviewer->can('attachRole', [$developer, $role]))->toBeFalse();
    expect($codeReviewer->can('detachRole', [$developer, $role]))->toBeFalse();
})->with([
    Role::CODE_REVIEWER,
    Role::QUALITY_ASSURANCE,
    Role::DEV_COMPLIANCE,
    Role::ARTIST,
    Role::MODERATOR,
    Role::ADMINISTRATOR,
]);

it('does not let code reviewers attach a role that is not in the role list', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $user = createUserWithRolesForDevRoleTest();
    $moderatorRole = findRoleForDevRoleTest(Role::MODERATOR);

    // ACT
    $this->actingAs($codeReviewer);
    Livewire::test(Roles::class, ['record' => $user->username])
        ->callAction(TestAction::make(AttachAction::class)->table(), ['recordId' => $moderatorRole->id]);

    // ASSERT
    expect($user->fresh()->hasRole(Role::MODERATOR))->toBeFalse();
});

it('does not let code reviewers change roles of other staff or admins', function (string $protectedRole) {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $target = createUserWithRolesForDevRoleTest(Role::DEVELOPER, $protectedRole);
    $developerRole = findRoleForDevRoleTest(Role::DEVELOPER);

    // ASSERT
    expect($codeReviewer->can('updateRoles', $target))->toBeFalse();
    expect($codeReviewer->can('attachRole', [$target, $developerRole]))->toBeFalse();
    expect($codeReviewer->can('detachRole', [$target, $developerRole]))->toBeFalse();
})->with([
    Role::CODE_REVIEWER,
    Role::QUALITY_ASSURANCE,
    Role::DEV_COMPLIANCE,
    Role::MODERATOR,
    Role::ADMINISTRATOR,
    Role::ROOT,
    Role::ENGINEER,
    Role::RELEASE_MANAGER,
    Role::TICKET_MANAGER,
]);

it('still lets code reviewers change the developer role of a developer with a non-staff role', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $artist = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::ARTIST);
    $developerRole = findRoleForDevRoleTest(Role::DEVELOPER);

    // ASSERT
    expect($codeReviewer->can('updateRoles', $artist))->toBeTrue();
    expect($codeReviewer->can('detachRole', [$artist, $developerRole]))->toBeTrue();
});

it('lets code reviewers change the developer role of a cheat investigator like any other developer', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $cheatInvestigator = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CHEAT_INVESTIGATOR);
    $developerRole = findRoleForDevRoleTest(Role::DEVELOPER);
    $juniorDeveloperRole = findRoleForDevRoleTest(Role::DEVELOPER_JUNIOR);

    // ASSERT
    expect($codeReviewer->can('updateRoles', $cheatInvestigator))->toBeTrue();
    expect($codeReviewer->can('attachRole', [$cheatInvestigator, $juniorDeveloperRole]))->toBeTrue();
    expect($codeReviewer->can('detachRole', [$cheatInvestigator, $developerRole]))->toBeTrue();
});

it('does not let code reviewers manage their own roles', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);
    $developerRole = findRoleForDevRoleTest(Role::DEVELOPER);
    $juniorDeveloperRole = findRoleForDevRoleTest(Role::DEVELOPER_JUNIOR);

    // ASSERT
    expect($codeReviewer->can('updateRoles', $codeReviewer))->toBeFalse();
    expect($codeReviewer->can('detachRole', [$codeReviewer, $developerRole]))->toBeFalse();
    expect($codeReviewer->can('detachRole', [$codeReviewer, $juniorDeveloperRole]))->toBeFalse();
});

it('still lets code reviewers open their own roles page', function () {
    // ARRANGE
    $codeReviewer = createUserWithRolesForDevRoleTest(Role::DEVELOPER, Role::CODE_REVIEWER);

    // ACT
    $response = $this->actingAs($codeReviewer)
        ->get(UserResource::getUrl('roles', ['record' => $codeReviewer]));

    // ASSERT
    $response->assertOk();
});

it('does not give regular developers any role management powers', function () {
    // ARRANGE
    $developer = createUserWithRolesForDevRoleTest(Role::DEVELOPER);
    $juniorDeveloper = createUserWithRolesForDevRoleTest(Role::DEVELOPER_JUNIOR);
    $developerRole = findRoleForDevRoleTest(Role::DEVELOPER);

    // ASSERT
    expect($developer->can('manageDeveloperRoles', User::class))->toBeFalse();
    expect($developer->can('updateRoles', $juniorDeveloper))->toBeFalse();
    expect($developer->can('attachRole', [$juniorDeveloper, $developerRole]))->toBeFalse();
    expect($developer->can('detachRole', [$juniorDeveloper, $developerRole]))->toBeFalse();
});

it('lets moderators attach roles they are allowed to assign', function () {
    // ARRANGE
    // regression: attachRole() used to read assignableRoles off the policy
    $moderator = createUserWithRolesForDevRoleTest(Role::MODERATOR);
    $target = createUserWithRolesForDevRoleTest();
    $developerRole = findRoleForDevRoleTest(Role::DEVELOPER);

    // ASSERT
    expect($moderator->can('attachRole', [$target, $developerRole]))->toBeTrue();
});
