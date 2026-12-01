<?php

namespace Tests\Feature;

use App\Mail\InviteMail;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    private const MAIL_FAILURE_MESSAGE = 'Saved, but the invite email could not be sent. Check the mail settings, then use Send invite to try again.';

    /**
     * @return array<string, array{string, string}>
     */
    public static function userRoutes(): array
    {
        return [
            'index' => ['GET', '/users'],
            'store' => ['POST', '/users'],
            'invite' => ['POST', '/users/{user}/invite'],
            'destroy' => ['DELETE', '/users/{user}'],
        ];
    }

    #[DataProvider('userRoutes')]
    public function test_non_admin_gets_403_on_every_users_route(string $method, string $uri): void
    {
        $member = User::factory()->withPasskey()->create();

        $this->actingAs($member)->call($method, str_replace('{user}', (string) $member->id, $uri))->assertForbidden();
    }

    public function test_admin_sees_users_with_passkey_counts(): void
    {
        $admin = User::factory()->admin()->withPasskey()->create();
        $invited = User::factory()->create();
        $invited->invites()->create([
            'token_hash' => Invite::hashToken('pending'),
            'expires_at' => now()->addHour(),
        ]);
        $expiredInvitee = User::factory()->create();
        $expiredInvitee->invites()->create([
            'token_hash' => Invite::hashToken('expired'),
            'expires_at' => now()->subHour(),
        ]);

        $this->actingAs($admin)
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Users/Index')
                ->has('users', 3)
                ->where('users.0.id', $admin->id)
                ->where('users.0.is_admin', true)
                ->where('users.0.passkey_count', 1)
                ->where('users.0.has_pending_invite', false)
                ->where('users.1.id', $invited->id)
                ->where('users.1.passkey_count', 0)
                ->where('users.1.has_pending_invite', true)
                ->where('users.2.has_pending_invite', false)
            );
    }

    public function test_admin_can_invite_a_new_person(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->withPasskey()->create();

        $this->actingAs($admin)
            ->post('/users', ['email' => 'cook@example.com', 'name' => 'Cook'])
            ->assertRedirect('/users');

        $user = User::where('email', 'cook@example.com')->first();
        $this->assertNotNull($user);
        $this->assertFalse($user->is_admin);
        Mail::assertSent(InviteMail::class, fn ($mail) => $mail->hasTo('cook@example.com'));
    }

    public function test_inviting_an_existing_email_is_a_validation_error(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->withPasskey()->create();
        $existing = User::factory()->create(['email' => 'cook@example.com']);

        $this->actingAs($admin)
            ->post('/users', ['email' => 'cook@example.com', 'name' => 'Cook'])
            ->assertSessionHasErrors('email');

        Mail::assertNothingSent();
        $this->assertSame(0, $existing->invites()->count());
    }

    public function test_admin_can_resend_invite_and_revoke_passkeys(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->withPasskey()->create();
        $member = User::factory()->withPasskey()->create();
        $olderInvite = $member->invites()->create([
            'token_hash' => Invite::hashToken('older'),
            'expires_at' => now()->addHour(),
        ]);

        $this->actingAs($admin)
            ->post("/users/{$member->id}/invite", ['revoke_existing' => true])
            ->assertRedirect('/users');

        $this->assertSame(0, $member->passkeys()->count());
        $this->assertNotNull($olderInvite->fresh()->revoked_at);
        $this->assertSame(1, $member->invites()->whereNull('revoked_at')->count());
        Mail::assertSent(InviteMail::class, 1);
    }

    public function test_resending_without_revoking_keeps_passkeys(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->withPasskey()->create();
        $member = User::factory()->withPasskey()->create();

        $this->actingAs($admin)
            ->post("/users/{$member->id}/invite")
            ->assertRedirect('/users');

        $this->assertSame(1, $member->passkeys()->count());
        Mail::assertSent(InviteMail::class, 1);
    }

    public function test_invite_email_failure_on_store_keeps_user_and_shows_error(): void
    {
        $this->breakMailer();
        $admin = User::factory()->admin()->withPasskey()->create();

        $this->actingAs($admin)
            ->post('/users', ['email' => 'cook@example.com', 'name' => 'Cook'])
            ->assertRedirect('/users')
            ->assertSessionHas('error', self::MAIL_FAILURE_MESSAGE);

        $user = User::where('email', 'cook@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame(1, $user->invites()->count());
    }

    public function test_invite_email_failure_on_resend_shows_error(): void
    {
        $this->breakMailer();
        $admin = User::factory()->admin()->withPasskey()->create();
        $member = User::factory()->withPasskey()->create();

        $this->actingAs($admin)
            ->post("/users/{$member->id}/invite")
            ->assertRedirect('/users')
            ->assertSessionHas('error', self::MAIL_FAILURE_MESSAGE);

        $this->assertSame(1, $member->invites()->count());
    }

    /**
     * Make every outgoing mail fail the way an unreachable SMTP server would.
     */
    private function breakMailer(): void
    {
        Mail::shouldReceive('to')->andThrow(new TransportException('Connection refused'));
    }

    public function test_admin_cannot_remove_themselves(): void
    {
        $admin = User::factory()->admin()->withPasskey()->create();

        $this->actingAs($admin)
            ->delete("/users/{$admin->id}")
            ->assertRedirect('/users')
            ->assertSessionHas('error');

        $this->assertModelExists($admin);
    }

    public function test_admin_can_remove_another_user(): void
    {
        $admin = User::factory()->admin()->withPasskey()->create();
        $member = User::factory()->withPasskey()->create();
        $member->invites()->create([
            'token_hash' => Invite::hashToken('pending'),
            'expires_at' => now()->addHour(),
        ]);

        $this->actingAs($admin)
            ->delete("/users/{$member->id}")
            ->assertRedirect('/users');

        $this->assertModelMissing($member);
        $this->assertDatabaseMissing('passkeys', ['user_id' => $member->id]);
        $this->assertDatabaseMissing('invites', ['user_id' => $member->id]);
    }

    public function test_removing_a_user_ends_their_active_sessions(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->withPasskey()->create();
        $member = User::factory()->withPasskey()->create();
        DB::table('sessions')->insert([
            'id' => 'member-session',
            'user_id' => $member->id,
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->actingAs($admin)
            ->delete("/users/{$member->id}")
            ->assertRedirect('/users');

        $this->assertDatabaseMissing('sessions', ['id' => 'member-session']);
    }
}
