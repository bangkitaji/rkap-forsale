<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaAuthAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders_inertia_component_with_brand_props(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->has('brand.company_name')
            ->has('brand.logos.login')
            ->has('brand.logos.login_hero')
            ->has('i18nVersion')
            ->where('auth.user', null)
        );
    }

    public function test_user_can_login_via_inertia_post_endpoint(): void
    {
        $user = User::create([
            'name' => 'Inertia Tester',
            'email' => 'inertia@example.com',
            'password' => Hash::make('secret1234'),
        ]);

        $response = $this->post('/login', [
            'email' => 'inertia@example.com',
            'password' => 'secret1234',
            'remember' => true,
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::create([
            'name' => 'Inertia Tester',
            'email' => 'inertia@example.com',
            'password' => Hash::make('secret1234'),
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'inertia@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_profile_page_renders_inertia_component_with_user_data(): void
    {
        $user = User::create([
            'name' => 'Jane Profile',
            'email' => 'jane.profile@example.com',
            'password' => Hash::make('secret1234'),
        ]);

        $response = $this->actingAs($user)->get('/my-profile');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Auth/MyProfile')
            ->where('activeTab', 'profile')
            ->where('profile.name', 'Jane Profile')
            ->where('profile.email', 'jane.profile@example.com')
            ->where('auth.user.email', 'jane.profile@example.com')
        );
    }

    public function test_user_can_update_profile_via_inertia_put_endpoint(): void
    {
        $user = User::create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
            'password' => Hash::make('secret1234'),
        ]);

        $response = $this->actingAs($user)->put('/my-profile', [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ]);

        $response->assertRedirect(route('my-profile', ['tab' => 'profile']));
        $response->assertSessionHas('message_profile');
        $this->assertEquals('Updated Name', $user->fresh()->name);
        $this->assertEquals('updated@example.com', $user->fresh()->email);
    }

    public function test_user_with_must_change_password_can_update_password_via_inertia_endpoint(): void
    {
        $user = User::create([
            'name' => 'Forced User',
            'email' => 'forced@example.com',
            'password' => Hash::make('oldpassword'),
            'must_change_password' => true,
        ]);

        $this->be($user);

        $response = $this->put('/my-profile/password', [
            'current_password' => 'oldpassword',
            'new_password' => 'NewSecurePass123!',
            'new_password_confirmation' => 'NewSecurePass123!',
        ]);

        $response->assertRedirect(route('my-profile', ['tab' => 'security']));
        $response->assertSessionHas('message_security');

        $fresh = $user->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('NewSecurePass123!', $fresh->password));
    }

    public function test_i18n_dictionary_endpoint_returns_json_with_etag_and_immutable_cache(): void
    {
        $first = $this->get('/i18n/id.json');
        $first->assertOk();
        $first->assertHeader('Content-Type', 'application/json; charset=UTF-8');

        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $hash = trim((string) $etag, '"');
        $immutable = $this->get("/i18n/id.json?v={$hash}");
        $immutable->assertOk();
        $this->assertStringContainsString('immutable', (string) $immutable->headers->get('Cache-Control'));

        $notModified = $this->withHeaders(['If-None-Match' => $etag])->get("/i18n/id.json?v={$hash}");
        $notModified->assertStatus(304);
    }

    public function test_settings_cache_is_populated_and_invalidated_on_write_and_forget(): void
    {
        Setting::set('test_brand_key', 'Value A');
        $this->assertEquals('Value A', Setting::get('test_brand_key'));

        Setting::set('test_brand_key', 'Value B');
        $this->assertEquals('Value B', Setting::get('test_brand_key'));

        Setting::forget('test_brand_key');
        $this->assertNull(Setting::get('test_brand_key'));
    }
}
