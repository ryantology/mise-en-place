<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_page_lists_only_my_passkeys(): void
    {
        $user = User::factory()->withPasskey()->create();
        User::factory()->withPasskey()->create();

        $this->actingAs($user)
            ->get('/account')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Account/Index')
                ->has('passkeys', 1)
                ->where('passkeys.0.id', $user->passkeys()->first()->id)
                ->where('passkeys.0.name', 'Laptop')
                ->has('passkeys.0.created_at')
                ->has('passkeys.0.last_used_at')
                ->missing('passkeys.0.credential')
                ->missing('passkeys.0.credential_id')
            );
    }

    public function test_removing_my_last_passkey_is_refused(): void
    {
        $user = User::factory()->withPasskey()->create();
        $passkey = $user->passkeys()->first();

        $this->actingAs($user)
            ->from('/account')
            ->delete("/user/passkeys/{$passkey->id}")
            ->assertSessionHasErrors('passkey');

        $this->assertDatabaseHas('passkeys', ['id' => $passkey->id]);
    }

    public function test_removing_one_of_two_passkeys_works(): void
    {
        $user = User::factory()->withPasskey()->create();
        $first = $user->passkeys()->first();
        $second = $user->passkeys()->create([
            'name' => 'Phone',
            'credential_id' => Str::random(32),
            'credential' => ['fake' => true],
        ]);

        $this->actingAs($user)
            ->from('/account')
            ->delete("/user/passkeys/{$second->id}")
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('passkeys', ['id' => $second->id]);
        $this->assertDatabaseHas('passkeys', ['id' => $first->id]);
    }

    public function test_cannot_remove_someone_elses_passkey(): void
    {
        $user = User::factory()->withPasskey()->create();
        $otherPasskey = User::factory()->withPasskey()->create()->passkeys()->first();

        $this->actingAs($user)
            ->delete("/user/passkeys/{$otherPasskey->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('passkeys', ['id' => $otherPasskey->id]);
    }
}
