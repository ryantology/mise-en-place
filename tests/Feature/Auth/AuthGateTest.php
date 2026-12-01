<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthGateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'home' => ['GET', '/'],
            'recipes index' => ['GET', '/recipes'],
            'recipes create' => ['GET', '/recipes/create'],
            'recipes store' => ['POST', '/recipes'],
            'recipe show' => ['GET', '/recipes/1'],
            'recipe destroy' => ['DELETE', '/recipes/1'],
            'recipe print' => ['POST', '/recipes/1/print'],
            'printers index' => ['GET', '/printers'],
            'printers store' => ['POST', '/printers'],
            'printer status' => ['GET', '/printers/1/status'],
            'printer destroy' => ['DELETE', '/printers/1'],
            'users index' => ['GET', '/users'],
            'users store' => ['POST', '/users'],
            'users invite' => ['POST', '/users/1/invite'],
            'users destroy' => ['DELETE', '/users/1'],
            'passkey setup' => ['GET', '/setup-passkey'],
            'account' => ['GET', '/account'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_guests_are_redirected_to_login(string $method, string $uri): void
    {
        $this->call($method, $uri)->assertRedirect('/login');
    }

    public function test_login_page_is_public(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    public function test_signed_in_user_visiting_login_is_redirected_home(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/login')
            ->assertRedirect('/');
    }

    public function test_logout_ends_the_session(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_shared_auth_user_includes_admin_flag(): void
    {
        $admin = User::factory()->admin()->withPasskey()->create();

        $this->actingAs($admin)
            ->get('/')
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.id', $admin->id)
                ->where('auth.user.is_admin', true)
                ->where('auth.user.email', $admin->email)
            );
    }

    public function test_passkey_login_options_are_public(): void
    {
        $this->getJson('/passkeys/login/options')->assertOk();
    }

    public function test_passkey_login_options_allow_several_cancelled_prompts(): void
    {
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->getJson('/passkeys/login/options')->assertOk();
        }
    }

    public function test_health_check_stays_public(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_there_is_no_password_or_registration_route(): void
    {
        $this->assertFalse(Route::has('register'));
        $this->assertFalse(Route::has('password.request'));
    }
}
