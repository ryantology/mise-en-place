<?php

namespace Tests\Feature\Auth;

use App\Mail\InviteMail;
use App\Models\Invite;
use App\Models\User;
use App\Services\InviteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passkeys\Passkey;
use Tests\TestCase;

class InviteTest extends TestCase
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

    private function createPasskey(User $user): Passkey
    {
        return $user->passkeys()->create([
            'name' => 'Laptop',
            'credential_id' => Str::random(32),
            'credential' => ['fake' => true],
        ]);
    }

    public function test_valid_invite_signs_in_and_sends_to_passkey_setup(): void
    {
        $user = User::factory()->create();
        $url = $this->issueInvite($user);

        $this->get($url)
            ->assertRedirect('/setup-passkey')
            ->assertSessionHas('passkey_invite_id', Invite::sole()->id);

        $this->assertAuthenticatedAs($user);
    }

    public function test_expired_invite_is_rejected(): void
    {
        $user = User::factory()->create();
        $url = $this->issueInvite($user);

        $this->travel(24 * 60 + 1)->minutes();

        $this->get($url)
            ->assertRedirect('/login')
            ->assertSessionHas('error', fn (string $error) => str_contains($error, 'expired'));

        $this->assertGuest();
    }

    public function test_used_invite_is_rejected(): void
    {
        $user = User::factory()->create();
        $url = $this->issueInvite($user);
        Invite::sole()->update(['used_at' => now()]);

        $this->get($url)->assertRedirect('/login')->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_unknown_token_is_rejected(): void
    {
        $this->get('/invites/'.Str::random(64))->assertRedirect('/login')->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_invite_link_guessing_is_throttled_separately_from_passkey_sign_in(): void
    {
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->getJson('/passkeys/login/options')->assertOk();
            $this->get('/invites/'.Str::random(64))->assertRedirect('/login');
        }

        $this->get('/invites/'.Str::random(64))->assertTooManyRequests();
    }

    public function test_reissued_invite_invalidates_the_older_link(): void
    {
        $user = User::factory()->create();
        $firstUrl = $this->issueInvite($user);
        $secondUrl = $this->issueInvite($user);

        $this->get($firstUrl)->assertRedirect('/login');
        $this->assertGuest();

        $this->get($secondUrl)->assertRedirect('/setup-passkey');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invite_tokens_are_stored_hashed(): void
    {
        $user = User::factory()->create();
        $url = $this->issueInvite($user);
        $token = Str::afterLast($url, '/');

        $this->assertSame(hash('sha256', $token), Invite::sole()->token_hash);
    }

    public function test_invite_asks_before_replacing_another_signed_in_user(): void
    {
        $other = User::factory()->withPasskey()->create(['name' => 'Signed In Cook', 'email' => 'signed-in@example.com']);
        $invitee = User::factory()->create(['name' => 'New Cook', 'email' => 'new-cook@example.com']);
        $url = $this->issueInvite($invitee);

        $this->actingAs($other)->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/ConfirmInviteSwitch')
                ->where('currentUserEmail', 'signed-in@example.com')
                ->where('inviteeEmail', 'new-cook@example.com'));

        $this->assertAuthenticatedAs($other);
        $this->assertFalse(session()->has('passkey_invite_id'));
    }

    public function test_confirming_the_switch_signs_in_the_invitee(): void
    {
        $other = User::factory()->withPasskey()->create();
        $invitee = User::factory()->create();
        $url = $this->issueInvite($invitee);

        $this->actingAs($other)->get($url)->assertOk();
        $this->post($url)->assertRedirect('/setup-passkey');

        $this->assertAuthenticatedAs($invitee);
        $this->assertSame(Invite::sole()->id, session('passkey_invite_id'));

        // Passkey setup now runs as the invitee, so a new passkey cannot attach
        // to the account that was signed in before.
        $this->get('/setup-passkey')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.email', $invitee->email));
    }

    public function test_confirming_the_switch_with_an_invalid_invite_keeps_the_current_user(): void
    {
        $other = User::factory()->withPasskey()->create();

        $this->actingAs($other)
            ->post('/invites/'.Str::random(64))
            ->assertRedirect('/login')
            ->assertSessionHas('error');

        $this->assertAuthenticatedAs($other);
    }

    public function test_invite_for_the_already_signed_in_user_proceeds_without_asking(): void
    {
        $invitee = User::factory()->withPasskey()->create();
        $url = $this->issueInvite($invitee);

        $this->actingAs($invitee)->get($url)->assertRedirect('/setup-passkey');

        $this->assertAuthenticatedAs($invitee);
        $this->assertSame(Invite::sole()->id, session('passkey_invite_id'));
    }

    public function test_invitee_cannot_reach_app_before_registering_a_passkey(): void
    {
        $user = User::factory()->create();
        $this->get($this->issueInvite($user));

        $this->get('/recipes')->assertRedirect('/setup-passkey');
    }

    public function test_invitee_with_existing_passkey_must_still_finish_setup(): void
    {
        $user = User::factory()->withPasskey()->create();
        $this->get($this->issueInvite($user));

        $this->get('/')->assertRedirect('/setup-passkey');
    }

    public function test_user_without_passkeys_is_sent_to_setup(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect('/setup-passkey');
    }

    public function test_setup_page_renders_for_invitee(): void
    {
        $user = User::factory()->create();
        $this->get($this->issueInvite($user));

        $this->get('/setup-passkey')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/SetupPasskey'));
    }

    public function test_registering_a_passkey_consumes_the_invite(): void
    {
        $user = User::factory()->create();
        $this->get($this->issueInvite($user));

        PasskeyRegistered::dispatch($user, $this->createPasskey($user));

        $this->assertNotNull(Invite::sole()->used_at);
        $this->assertFalse(session()->has('passkey_invite_id'));
        $this->get('/')->assertOk();
    }

    public function test_registering_a_passkey_for_another_user_does_not_consume_the_invite(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->get($this->issueInvite($user));

        PasskeyRegistered::dispatch($other, $this->createPasskey($other));

        $this->assertNull(Invite::sole()->used_at);
        $this->assertTrue(session()->has('passkey_invite_id'));
    }

    public function test_cancelled_registration_keeps_the_link_usable(): void
    {
        $user = User::factory()->create();
        $url = $this->issueInvite($user);

        $this->get($url)->assertRedirect('/setup-passkey');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->get($url)->assertRedirect('/setup-passkey');
        $this->assertAuthenticatedAs($user);
    }

    public function test_issue_with_revoke_deletes_existing_passkeys(): void
    {
        $user = User::factory()->withPasskey()->create();

        $this->issueInvite($user, revokeExistingPasskeys: true);

        $this->assertFalse($user->hasPasskeysEnabled());
    }

    public function test_issue_without_revoke_keeps_existing_passkeys(): void
    {
        $user = User::factory()->withPasskey()->create();

        $this->issueInvite($user);

        $this->assertTrue($user->hasPasskeysEnabled());
    }

    public function test_invite_email_is_sent_with_the_link(): void
    {
        $result = app(InviteService::class)->inviteNewUser('cook@example.com', 'Cook');

        $this->assertSame('Cook', $result['user']->name);
        $this->assertFalse($result['user']->is_admin);
        Mail::assertSent(InviteMail::class, fn (InviteMail $mail) => $mail->hasTo('cook@example.com')
            && $mail->url === $result['url']
            && str_contains($mail->url, '/invites/'));
    }
}
