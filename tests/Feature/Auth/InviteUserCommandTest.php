<?php

namespace Tests\Feature\Auth;

use App\Mail\InviteMail;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class InviteUserCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_command_creates_admin_and_prints_link(): void
    {
        $this->artisan('user:invite', ['email' => 'admin@example.com', 'name' => 'Admin', '--admin' => true])
            ->expectsOutputToContain('/invites/')
            ->assertExitCode(0);

        $admin = User::where('email', 'admin@example.com')->sole();
        $this->assertTrue($admin->is_admin);
        $this->assertSame('Admin', $admin->name);
        Mail::assertSent(InviteMail::class, fn (InviteMail $mail) => $mail->hasTo('admin@example.com'));
    }

    public function test_command_without_admin_flag_creates_regular_user(): void
    {
        $this->artisan('user:invite', ['email' => 'cook@example.com', 'name' => 'Cook'])
            ->assertExitCode(0);

        $this->assertFalse(User::where('email', 'cook@example.com')->sole()->is_admin);
    }

    public function test_command_reissues_for_existing_user_and_keeps_passkeys(): void
    {
        $user = User::factory()->withPasskey()->create(['email' => 'cook@example.com']);

        $this->artisan('user:invite', ['email' => 'cook@example.com', 'name' => 'Cook'])
            ->expectsOutputToContain('/invites/')
            ->assertExitCode(0);

        $this->assertSame(1, User::count());
        $this->assertTrue($user->hasPasskeysEnabled());
        $this->assertSame(1, Invite::where('user_id', $user->id)->count());
    }

    public function test_command_admin_flag_promotes_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'cook@example.com']);

        $this->artisan('user:invite', ['email' => 'cook@example.com', 'name' => 'Cook', '--admin' => true])
            ->assertExitCode(0);

        $this->assertTrue($user->fresh()->is_admin);
    }

    public function test_command_revoke_existing_deletes_passkeys(): void
    {
        $user = User::factory()->withPasskey()->create(['email' => 'cook@example.com']);

        $this->artisan('user:invite', ['email' => 'cook@example.com', 'name' => 'Cook', '--revoke-existing' => true])
            ->assertExitCode(0);

        $this->assertFalse($user->hasPasskeysEnabled());
    }

    public function test_reinviting_an_admin_without_admin_flag_keeps_admin_and_name(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@example.com', 'name' => 'Original Name']);

        $this->artisan('user:invite', ['email' => 'admin@example.com', 'name' => 'Different Name'])
            ->assertExitCode(0);

        $admin->refresh();
        $this->assertTrue($admin->is_admin);
        $this->assertSame('Original Name', $admin->name);
    }

    public function test_command_prints_link_and_warns_when_email_fails(): void
    {
        Mail::shouldReceive('to')->andThrow(new TransportException('Connection refused'));

        $this->artisan('user:invite', ['email' => 'cook@example.com', 'name' => 'Cook'])
            ->expectsOutputToContain('/invites/')
            ->expectsOutputToContain('could not be sent')
            ->assertExitCode(1);

        $this->assertTrue(User::where('email', 'cook@example.com')->sole()->invites()->sole()->isUsable());
    }
}
