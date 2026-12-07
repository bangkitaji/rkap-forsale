<?php

namespace Tests\Feature;

use App\Helpers\SsoHelper;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GoogleSsoAuthTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $perm = Permission::firstOrCreate(['name' => 'settings.show', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $this->admin = User::factory()->create([
            'email' => 'admin@company.co.id',
            'password' => Hash::make('Password123!'),
            'must_change_password' => false,
        ]);
        $this->admin->assignRole($role);
    }

    public function test_admin_can_configure_and_reset_google_sso_settings(): void
    {
        $this->actingAs($this->admin);

        $this->get('/settings/sso')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/SsoSettings')
                ->where('sso.google_enabled', false)
            );

        $this->put('/settings/sso/google', [
            'google_enabled' => true,
            'client_id' => 'test-client-id.apps.googleusercontent.com',
            'client_secret' => 'test-client-secret',
            'redirect_uri' => 'https://rkap.company.co.id/auth/google/callback',
            'allowed_domains' => 'company.co.id, Sub.Company.co.id',
        ])->assertRedirect();

        $this->assertTrue(SsoHelper::isGoogleReady());
        $this->assertEquals('test-client-id.apps.googleusercontent.com', SsoHelper::clientId());
        $this->assertEquals('test-client-secret', SsoHelper::clientSecret());
        $this->assertEquals(['company.co.id', 'sub.company.co.id'], SsoHelper::allowedDomains());
        // Secret stored encrypted in settings table, not plaintext
        $this->assertNotEquals('test-client-secret', Setting::get(SsoHelper::KEY_CLIENT_SECRET));

        // Reset back to .env defaults
        $this->delete('/settings/sso/google')->assertRedirect();
        $this->assertFalse(SsoHelper::isCustom());
    }

    public function test_non_admin_cannot_access_sso_settings(): void
    {
        $regular = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($regular);

        $this->get('/settings/sso')->assertForbidden();
        $this->put('/settings/sso/google', ['google_enabled' => true])->assertForbidden();
        $this->delete('/settings/sso/google')->assertForbidden();
    }

    public function test_login_page_exposes_google_sso_flag_and_redirect(): void
    {
        $this->enableGoogleSso();

        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('googleSsoEnabled', true)
                ->where('googleWorkspaceDomains', ['company.co.id'])
            );

        $provider = Mockery::mock();
        $provider->shouldReceive('with')
            ->once()
            ->with(['prompt' => 'select_account', 'hd' => 'company.co.id'])
            ->andReturnSelf();
        $provider->shouldReceive('redirect')
            ->once()
            ->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/redirect')
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_google_callback_authenticates_registered_workspace_user_and_skips_force_password(): void
    {
        $this->enableGoogleSso();

        $user = User::factory()->create([
            'email' => 'pegawai@company.co.id',
            'password' => null,
            'must_change_password' => true,
        ]);

        $this->mockSocialiteCallback(
            id: 'google-uid-123',
            email: 'pegawai@company.co.id',
            avatar: 'https://lh3.googleusercontent.com/avatar.png',
            rawUser: ['email_verified' => true, 'hd' => 'company.co.id'],
        );

        $this->get('/auth/google/callback')->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertEquals('google-uid-123', $user->google_id);
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->last_login_at);

        // SSO session is not blocked by ForcePasswordChange
        $this->get('/my-profile')->assertOk();
    }

    public function test_google_callback_rejects_unregistered_user_in_invite_only_mode(): void
    {
        $this->enableGoogleSso();

        $this->mockSocialiteCallback(
            id: 'google-uid-999',
            email: 'belum.terdaftar@company.co.id',
            avatar: null,
            rawUser: ['email_verified' => true, 'hd' => 'company.co.id'],
        );

        $this->get('/auth/google/callback')
            ->assertRedirect('/login')
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'belum.terdaftar@company.co.id']);
    }

    public function test_google_callback_rejects_disallowed_domain_and_unverified_email(): void
    {
        $this->enableGoogleSso();

        User::factory()->create(['email' => 'personal@gmail.com']);

        $this->mockSocialiteCallback(
            id: 'google-uid-gmail',
            email: 'personal@gmail.com',
            avatar: null,
            rawUser: ['email_verified' => true],
        );

        $this->get('/auth/google/callback')
            ->assertRedirect('/login')
            ->assertSessionHas('error');
        $this->assertGuest();

        $this->mockSocialiteCallback(
            id: 'google-uid-unverified',
            email: 'pegawai@company.co.id',
            avatar: null,
            rawUser: ['email_verified' => false, 'hd' => 'company.co.id'],
        );

        $this->get('/auth/google/callback')
            ->assertRedirect('/login')
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_admin_can_create_sso_only_user_and_password_login_guides_to_sso(): void
    {
        $this->actingAs($this->admin);

        $this->post('/settings/user-management/users', [
            'name' => 'User SSO Only',
            'email' => 'sso.only@company.co.id',
            'sso_only' => true,
            'roles' => ['admin'],
        ])->assertRedirect();

        $ssoUser = User::where('email', 'sso.only@company.co.id')->firstOrFail();
        $this->assertNull($ssoUser->password);
        $this->assertFalse($ssoUser->must_change_password);

        auth()->logout();

        $this->post('/login', [
            'email' => 'sso.only@company.co.id',
            'password' => 'Anything123!',
        ])->assertSessionHasErrors('email');
    }

    private function enableGoogleSso(): void
    {
        SsoHelper::saveSettings([
            'google_enabled' => true,
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'redirect_uri' => '/auth/google/callback',
            'allowed_domains' => 'company.co.id',
        ]);
    }

    private function mockSocialiteCallback(string $id, string $email, ?string $avatar, array $rawUser): void
    {
        $socialiteUser = Mockery::mock(SocialiteUserContract::class);
        $socialiteUser->shouldReceive('getId')->andReturn($id);
        $socialiteUser->shouldReceive('getEmail')->andReturn($email);
        $socialiteUser->shouldReceive('getAvatar')->andReturn($avatar);
        $socialiteUser->user = $rawUser;

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }
}
