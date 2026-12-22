<?php

declare(strict_types=1);

namespace Tests\Feature\Community\Controllers;

use App\Community\Enums\UserSettingsPageTab;
use App\Enums\Permissions;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function testSettingsPageUsesProfileAsTheDefaultInitialTab(): void
    {
        // Arrange
        /** @var User $user */
        $user = User::factory()->create(['motto' => '']);

        // Act
        $response = $this->actingAs($user)->get(route('settings'));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('settings')
            ->where('initialTab', UserSettingsPageTab::Profile->value)
        );
    }

    public function testSettingsPageUsesTheRequestedInitialTab(): void
    {
        // Arrange
        /** @var User $user */
        $user = User::factory()->create(['motto' => '']);

        // Act
        $response = $this->actingAs($user)->get(route('settings', ['tab' => 'account']));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('initialTab', UserSettingsPageTab::Account->value)
        );
    }

    public function testSettingsPageFallsBackToProfileForAnInvalidInitialTab(): void
    {
        // Arrange
        /** @var User $user */
        $user = User::factory()->create(['motto' => '']);

        // Act
        $response = $this->actingAs($user)->get(route('settings', ['tab' => 'bogus']));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('initialTab', UserSettingsPageTab::Profile->value)
        );
    }

    public function testUpdatePassword(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'password' => Hash::make('giraffe-telescope-banana'),
            'connect_token' => 'foo',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.password.update'), [
                'currentPassword' => 'giraffe-telescope-banana',
                'newPassword' => 'walrus-clarinet-sunset',
            ]);

        // Assert
        $response->assertStatus(200)->assertJson(['success' => true]);

        $user = $user->fresh();
        $this->assertTrue(Hash::check('walrus-clarinet-sunset', $user->password));
        $this->assertTrue($user->connect_token !== 'foo');
    }

    public function testUpdatePasswordWithWrongCurrentPassword(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'password' => Hash::make('giraffe-telescope-banana'),
            'connect_token' => 'foo',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.password.update'), [
                'currentPassword' => 'wrong-password-here',
                'newPassword' => 'walrus-clarinet-sunset',
            ]);

        // Assert
        $response->assertStatus(422)->assertJson(['message' => 'Incorrect credentials.']);
    }

    public function testUpdatePasswordAsUsername(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'username' => 'MyUsernameLongEnough',
            'password' => Hash::make('giraffe-telescope-banana'),
            'connect_token' => 'foo',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.password.update'), [
                'currentPassword' => 'giraffe-telescope-banana',
                'newPassword' => 'MyUsernameLongEnough',
            ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['newPassword']);
    }

    public function testUpdateEmail(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'email' => 'foo@bar.com',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.email.update'), [
                'newEmail' => 'bar@baz.com',
            ]);

        // Assert
        $response->assertStatus(200);

        $user = $user->fresh();
        $this->assertEquals('bar@baz.com', $user->email);
        $this->assertEquals(Permissions::Unregistered, (int) $user->getAttribute('Permissions'));
        $this->assertNull($user->email_verified_at);
    }

    public function testUpdateEmailKeepsTheSupporterRole(): void
    {
        // Arrange
        $this->withoutMiddleware();
        $this->seed(RolesTableSeeder::class);

        /** @var User $user */
        $user = User::factory()->create(['email' => 'foo@bar.com']);
        $user->assignRole(Role::SUPPORTER);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.email.update'), [
                'newEmail' => 'bar@baz.com',
            ]);

        // Assert
        $response->assertStatus(200);

        $this->assertEquals([Role::SUPPORTER], $user->fresh()->getRoleNames()->all());
    }

    public function testCheckUsernameChangeRequestWithValidUsername(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'username' => 'Scott',
            'display_name' => 'Scott',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->postJson(route('api.settings.name-change-request.check'), [
                'newDisplayName' => 'Scott123456712',
            ]);

        // Assert
        $response->assertStatus(200);
    }

    public function testCheckUsernameChangeRequestWithTakenUsername(): void
    {
        // Arrange
        $this->withoutMiddleware();

        User::factory()->create(['username' => 'TakenName', 'display_name' => 'TakenName']);

        /** @var User $user */
        $user = User::factory()->create([
            'username' => 'Scott',
            'display_name' => 'Scott',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->postJson(route('api.settings.name-change-request.check'), [
                'newDisplayName' => 'TakenName',
            ]);

        // Assert
        $response->assertStatus(422);
    }

    public function testUpdateUsername(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'username' => 'Scott',
            'display_name' => 'Scott',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->postJson(route('api.settings.name-change-request.store'), [
                'newDisplayName' => 'Scott123456712',
            ]);

        // Assert
        $response->assertStatus(200);

        $this->assertDatabaseHas('user_usernames', [
            'user_id' => $user->id,
            'username' => 'Scott123456712',
            'approved_at' => null,
        ]);
    }

    public function testUpdateUsernameWithOnlyCapitalizationChange(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'username' => 'scott',
            'display_name' => 'scott',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->postJson(route('api.settings.name-change-request.store'), [
                'newDisplayName' => 'Scott',
            ]);

        // Assert
        $response->assertStatus(200);

        $user = $user->fresh();
        $this->assertEquals('Scott', $user->display_name); // instantly makes the update

        $this->assertDatabaseMissing('user_usernames', [ // does not make an approval request record
            'user_id' => $user->id,
            'username' => 'Scott',
        ]);
    }

    public function testUpdateProfile(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'email_verified_at' => Carbon::now(),
            'motto' => '',
            'is_user_wall_active' => false,
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.profile.update'), [
                'isUserWallActive' => true,
                'motto' => 'New motto',
            ]);

        // Assert
        $response->assertStatus(200);

        $user = $user->fresh();
        $this->assertEquals('New motto', $user->motto);
        $this->assertEquals(true, $user->is_user_wall_active);
    }

    public function testUpdateLocale(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'locale' => 'en_US',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.locale.update'), [
                'locale' => 'pt_BR',
            ]);

        // Assert
        $response->assertStatus(200);

        $user = $user->fresh();
        $this->assertEquals('pt_BR', $user->locale);
    }

    public function testUpdateLocaleWithInvalidLocale(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'locale' => 'en_US',
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.locale.update'), [
                'locale' => 'KLINGON',
            ]);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['locale']);
    }

    public function testUpdatePreferences(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'preferences_bitfield' => 1111,
        ]);

        // Act
        $response = $this->actingAs($user)
            ->putJson(route('api.settings.preferences.update'), [
                'preferencesBitfield' => 2222,
            ]);

        // Assert
        $response->assertStatus(200);

        $user = $user->fresh();
        $this->assertEquals(2222, $user->preferences_bitfield);
    }

    public function testResetWebApiKey(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'web_api_key' => 'foo',
        ]);

        // Act
        $response = $this->actingAs($user)->deleteJson(route('api.settings.keys.web.destroy'));

        // Assert
        $response->assertStatus(200)->assertJsonStructure(['newKey']);
        $this->assertNotEquals('foo', $response->json('newKey'));
    }

    public function testResetConnectApiKey(): void
    {
        // Arrange
        $this->withoutMiddleware();

        /** @var User $user */
        $user = User::factory()->create([
            'connect_token' => 'foo',
        ]);

        // Act
        $response = $this->actingAs($user)->deleteJson(route('api.settings.keys.connect.destroy'));

        // Assert
        $response->assertStatus(200)->assertJson(['success' => true]);

        $user = $user->fresh();
        $this->assertNotEquals('foo', $user->connect_token);
    }
}
