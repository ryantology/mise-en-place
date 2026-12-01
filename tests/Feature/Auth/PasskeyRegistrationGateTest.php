<?php

namespace Tests\Feature\Auth;

use App\Models\Invite;
use App\Models\User;
use App\Services\InviteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasskeyRegistrationGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    private function issueInvite(User $user, bool $revokeExistingPasskeys = false): string
    {
        return app(InviteService::class)->issue($user, $revokeExistingPasskeys);
    }

    public function test_valid_invite_session_can_fetch_registration_options(): void
    {
        $user = User::factory()->create();
        $this->get($this->issueInvite($user));

        $this->getJson('/user/passkeys/options')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_with_a_passkey_can_fetch_registration_options_for_another(): void
    {
        $this->actingAs(User::factory()->withPasskey()->create())
            ->getJson('/user/passkeys/options')
            ->assertOk();
    }

    public function test_user_without_passkeys_or_invite_cannot_fetch_registration_options(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/user/passkeys/options')
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_user_without_passkeys_or_invite_cannot_store_a_passkey(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/user/passkeys', ['name' => 'Laptop'])
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_session_whose_invite_was_replaced_cannot_fetch_registration_options(): void
    {
        $user = User::factory()->create();
        $this->get($this->issueInvite($user));
        $this->issueInvite($user);

        $this->getJson('/user/passkeys/options')->assertForbidden();

        $this->assertGuest();
    }

    public function test_session_whose_invite_expired_cannot_fetch_registration_options(): void
    {
        $user = User::factory()->create();
        $this->get($this->issueInvite($user));

        $this->travel(Invite::LIFETIME_HOURS * 60 + 1)->minutes();

        $this->getJson('/user/passkeys/options')->assertForbidden();
        $this->assertGuest();
    }

    public function test_stale_invite_session_is_signed_out_of_the_setup_page(): void
    {
        $user = User::factory()->withPasskey()->create();
        $this->get($this->issueInvite($user));
        $this->issueInvite($user);

        $this->get('/')->assertRedirect('/setup-passkey');
        $this->get('/setup-passkey')
            ->assertRedirect('/login')
            ->assertSessionHas('error', fn (string $error) => str_contains($error, 'expired'));

        $this->assertGuest();
    }

    public function test_revoking_passkeys_signs_out_an_existing_session(): void
    {
        $user = User::factory()->withPasskey()->create();
        $this->actingAs($user);

        $this->issueInvite($user, revokeExistingPasskeys: true);

        $this->get('/')->assertRedirect('/setup-passkey');
        $this->get('/setup-passkey')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_revoking_passkeys_deletes_stored_sessions_and_cycles_remember_token(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->withPasskey()->create();
        $otherUser = User::factory()->create();
        $originalRememberToken = $user->remember_token;
        foreach ([$user, $otherUser] as $sessionOwner) {
            DB::table('sessions')->insert([
                'id' => 'session-'.$sessionOwner->id,
                'user_id' => $sessionOwner->id,
                'payload' => '',
                'last_activity' => now()->timestamp,
            ]);
        }

        $this->issueInvite($user, revokeExistingPasskeys: true);

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $otherUser->id]);
        $this->assertNotSame($originalRememberToken, $user->fresh()->remember_token);
    }
}
