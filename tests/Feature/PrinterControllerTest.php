<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\Recipe;
use App\Models\User;
use App\Services\ReceiptFormatterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PrinterControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withPasskey()->create());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function printerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'shim-token-value',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createPrinter(array $overrides = []): Printer
    {
        return Printer::create(array_merge([
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'shim-token-value',
            'is_default' => true,
        ], $overrides));
    }

    private function actAsAdmin(): User
    {
        $admin = User::factory()->admin()->withPasskey()->create();
        $this->actingAs($admin);

        return $admin;
    }

    private function codeFromCommand(string $command): string
    {
        return basename(trim(strrchr($command, ' ')));
    }

    public function test_admin_can_add_printer_with_generated_token(): void
    {
        $this->actAsAdmin();

        $response = $this->post('/printers', $this->printerPayload([
            'shim_token' => null,
            'token_source' => 'generate',
        ]));

        $response->assertRedirect('/printers');
        $printer = Printer::firstOrFail();
        $this->assertSame(48, strlen($printer->shim_token));
        $this->assertTrue($printer->shim_token_generated);

        $flash = session('relay_setup');
        $this->assertSame($printer->id, $flash['printer_id']);
        $this->assertStringContainsString('/relay-setup/', $flash['command']);
        $this->assertStringNotContainsString($printer->shim_token, json_encode($flash));
        $this->assertStringNotContainsString($printer->shim_token, $response->getContent());
    }

    public function test_members_cannot_generate_tokens(): void
    {
        $response = $this->post('/printers', $this->printerPayload([
            'shim_token' => null,
            'token_source' => 'generate',
        ]));

        $response->assertSessionHasErrors('token_source');
        $this->assertSame(0, Printer::count());
    }

    public function test_generate_mode_rejects_an_entered_token(): void
    {
        $this->actAsAdmin();

        $response = $this->post('/printers', $this->printerPayload(['token_source' => 'generate']));

        $response->assertSessionHasErrors('shim_token');
        $this->assertSame(0, Printer::count());
    }

    public function test_manual_token_still_works(): void
    {
        $this->post('/printers', $this->printerPayload(['token_source' => 'manual']))
            ->assertRedirect('/printers');

        $printer = Printer::firstOrFail();
        $this->assertSame('shim-token-value', $printer->shim_token);
        $this->assertFalse($printer->shim_token_generated);
        $this->assertNull(session('relay_setup'));
    }

    public function test_admin_can_create_new_install_command_without_changing_token(): void
    {
        $this->actAsAdmin();
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->post("/printers/{$printer->id}/setup-link")->assertRedirect('/printers');
        $firstCode = $this->codeFromCommand(session('relay_setup')['command']);

        $this->post("/printers/{$printer->id}/setup-link")->assertRedirect('/printers');
        $secondCommand = session('relay_setup')['command'];

        $this->assertSame('shim-token-value', $printer->fresh()->shim_token);
        $this->postJson("/relay-setup/{$firstCode}")->assertNotFound();
        $this->postJson('/relay-setup/'.$this->codeFromCommand($secondCommand))
            ->assertOk()
            ->assertJson(['token' => 'shim-token-value']);
    }

    public function test_members_cannot_create_install_commands(): void
    {
        $printer = $this->createPrinter();

        $this->post("/printers/{$printer->id}/setup-link")->assertForbidden();
    }

    public function test_changing_endpoint_of_generated_printer_rotates_token(): void
    {
        $this->actAsAdmin();
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://other.example.com',
        ])->assertRedirect('/printers');

        $printer->refresh();
        $this->assertNotSame('shim-token-value', $printer->shim_token);
        $this->assertSame(48, strlen($printer->shim_token));
        $this->assertTrue($printer->shim_token_generated);
        $this->assertSame($printer->id, session('relay_setup')['printer_id']);
        $this->assertStringContainsString('/relay-setup/', session('relay_setup')['command']);
    }

    public function test_entering_a_token_by_hand_marks_it_as_not_generated(): void
    {
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'typed-by-hand',
        ])->assertRedirect('/printers');

        $printer->refresh();
        $this->assertSame('typed-by-hand', $printer->shim_token);
        $this->assertFalse($printer->shim_token_generated);
        $this->assertNull(session('relay_setup'));
    }

    public function test_entering_a_token_by_hand_voids_earlier_install_commands(): void
    {
        $this->actAsAdmin();
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->post("/printers/{$printer->id}/setup-link");
        $code = $this->codeFromCommand(session('relay_setup')['command']);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://other.example.com',
            'shim_token' => 'typed-by-hand',
        ])->assertRedirect('/printers');

        $this->postJson("/relay-setup/{$code}")->assertNotFound();
    }

    public function test_member_changing_endpoint_of_generated_printer_without_token_is_rejected(): void
    {
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://other.example.com',
        ])->assertSessionHasErrors('shim_token');

        $printer->refresh();
        $this->assertSame('shim-token-value', $printer->shim_token);
        $this->assertSame('https://printer.example.com', $printer->endpoint_url);
        $this->assertNull(session('relay_setup'));
    }

    public function test_rotation_without_reentered_access_secret_saves_nothing(): void
    {
        $this->actAsAdmin();
        $printer = $this->createPrinter([
            'shim_token_generated' => true,
            'cf_access_client_id' => 'client-id',
            'cf_access_client_secret' => 'client-secret',
        ]);

        $this->post("/printers/{$printer->id}/setup-link");
        $code = $this->codeFromCommand(session('relay_setup')['command']);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://other.example.com',
            'cf_access_client_id' => 'client-id',
        ])->assertSessionHasErrors('cf_access_client_secret');

        $this->assertSame('shim-token-value', $printer->fresh()->shim_token);
        $this->assertSame('https://printer.example.com', $printer->fresh()->endpoint_url);
        $this->postJson("/relay-setup/{$code}")->assertOk();
    }

    public function test_changing_the_token_clears_relay_set_up_at(): void
    {
        $this->actAsAdmin();
        $printer = $this->createPrinter(['shim_token_generated' => true, 'relay_set_up_at' => now()]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://other.example.com',
        ])->assertRedirect('/printers');
        $this->assertNull($printer->fresh()->relay_set_up_at);

        $printer->update(['relay_set_up_at' => now()]);
        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://other.example.com',
            'shim_token' => 'typed-by-hand',
        ])->assertRedirect('/printers');
        $this->assertNull($printer->fresh()->relay_set_up_at);
    }

    public function test_rotation_voids_old_install_commands(): void
    {
        $this->actAsAdmin();
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->post("/printers/{$printer->id}/setup-link");
        $oldCode = $this->codeFromCommand(session('relay_setup')['command']);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://other.example.com',
        ])->assertRedirect('/printers');
        $newCode = $this->codeFromCommand(session('relay_setup')['command']);

        $this->postJson("/relay-setup/{$oldCode}")->assertNotFound();
        $this->postJson("/relay-setup/{$newCode}")
            ->assertOk()
            ->assertJson(['token' => $printer->fresh()->shim_token]);
    }

    public function test_editing_generated_printer_without_endpoint_change_keeps_token(): void
    {
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Renamed',
            'endpoint_url' => 'https://printer.example.com',
        ])->assertRedirect('/printers');

        $printer->refresh();
        $this->assertSame('Renamed', $printer->name);
        $this->assertSame('shim-token-value', $printer->shim_token);
        $this->assertTrue($printer->shim_token_generated);
        $this->assertNull(session('relay_setup'));
    }

    public function test_index_reports_relay_setup_state(): void
    {
        $this->actAsAdmin();
        $printer = $this->createPrinter(['shim_token_generated' => true]);

        $this->get('/printers')->assertInertia(fn ($page) => $page
            ->where('printers.0.shim_token_generated', true)
            ->where('printers.0.relay_setup_pending', false)
            ->where('printers.0.relay_set_up_at', null));

        $this->post("/printers/{$printer->id}/setup-link");
        $code = $this->codeFromCommand(session('relay_setup')['command']);

        $this->get('/printers')->assertInertia(fn ($page) => $page
            ->where('printers.0.relay_setup_pending', true)
            ->where('printers.0.relay_set_up_at', null));

        $this->postJson("/relay-setup/{$code}")->assertOk();

        $this->get('/printers')->assertInertia(fn ($page) => $page
            ->where('printers.0.relay_setup_pending', false)
            ->whereNot('printers.0.relay_set_up_at', null));
    }

    public function test_printers_page_loads(): void
    {
        $response = $this->get('/printers');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('Printers/Index'));
    }

    public function test_printers_page_shows_printers(): void
    {
        $this->createPrinter([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->component('Printers/Index')
            ->has('printers', 1)
            ->where('printers.0.name', 'Kitchen Printer')
            ->where('printers.0.endpoint_url', 'https://printer.example.com')
            ->where('printers.0.cf_access_client_id', 'client-id.example.com')
            ->where('printers.0.has_shim_token', true)
            ->where('printers.0.has_cf_access_client_secret', true)
            ->where('printers.0.is_default', true)
        );
    }

    public function test_printers_page_never_sends_secrets(): void
    {
        $this->createPrinter([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page->where('printers.0.has_shim_token', true));
        $this->assertStringNotContainsString('shim-token-value', $response->getContent());
        $this->assertStringNotContainsString('client-secret-value', $response->getContent());
    }

    public function test_printers_page_includes_recent_jobs(): void
    {
        $printer = $this->createPrinter();
        $recipe = Recipe::create([
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com',
            'shopping_list' => [],
            'mise_en_place' => [],
            'cooking_steps' => [],
        ]);
        $printer->printJobs()->create([
            'recipe_id' => $recipe->id,
            'status' => 'completed',
            'section' => 'all',
            'requested_at' => now(),
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->has('printers.0.recent_jobs', 1)
            ->where('printers.0.recent_jobs.0.recipe_title', 'Test Recipe')
        );
    }

    public function test_create_printer(): void
    {
        $response = $this->post('/printers', $this->printerPayload([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]));

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'cf_access_client_id' => 'client-id.example.com',
        ]);

        $printer = Printer::firstOrFail();
        $this->assertSame('shim-token-value', $printer->shim_token);
        $this->assertSame('client-secret-value', $printer->cf_access_client_secret);
    }

    public function test_create_printer_strips_trailing_slash_from_endpoint(): void
    {
        $this->post('/printers', $this->printerPayload([
            'endpoint_url' => 'https://printer.example.com/',
        ]));

        $this->assertDatabaseHas('printers', ['endpoint_url' => 'https://printer.example.com']);
    }

    public function test_first_printer_is_default(): void
    {
        $this->post('/printers', $this->printerPayload(['name' => 'First']));

        $this->assertDatabaseHas('printers', [
            'name' => 'First',
            'is_default' => true,
        ]);
    }

    public function test_second_printer_is_not_default(): void
    {
        $this->createPrinter(['name' => 'First']);

        $this->post('/printers', $this->printerPayload(['name' => 'Second']));

        $this->assertDatabaseHas('printers', [
            'name' => 'Second',
            'is_default' => false,
        ]);
    }

    public function test_create_printer_requires_name(): void
    {
        $response = $this->post('/printers', $this->printerPayload(['name' => '']));

        $response->assertSessionHasErrors('name');
    }

    public function test_create_printer_requires_endpoint_url(): void
    {
        $response = $this->post('/printers', $this->printerPayload(['endpoint_url' => '']));

        $response->assertSessionHasErrors('endpoint_url');
    }

    public function test_create_printer_requires_https_endpoint(): void
    {
        $this->post('/printers', $this->printerPayload(['endpoint_url' => 'http://printer.example.com']))
            ->assertSessionHasErrors('endpoint_url');

        $this->post('/printers', $this->printerPayload(['endpoint_url' => 'not-a-url']))
            ->assertSessionHasErrors('endpoint_url');

        $this->post('/printers', $this->printerPayload(['endpoint_url' => ['https://printer.example.com']]))
            ->assertSessionHasErrors('endpoint_url');

        $this->assertDatabaseCount('printers', 0);
    }

    /**
     * @return list<string>
     */
    private static function endpointUrlsWithExtraParts(): array
    {
        return [
            'https://printer.example.com/?token=abc',
            'https://printer.example.com/#section',
            'https://user:secret@printer.example.com',
            'https://user@printer.example.com',
        ];
    }

    public function test_create_printer_rejects_endpoint_with_query_fragment_or_credentials(): void
    {
        foreach (self::endpointUrlsWithExtraParts() as $endpointUrl) {
            $this->post('/printers', $this->printerPayload(['endpoint_url' => $endpointUrl]))
                ->assertSessionHasErrors('endpoint_url');
        }

        $this->assertDatabaseCount('printers', 0);
    }

    public function test_update_printer_rejects_endpoint_with_query_fragment_or_credentials(): void
    {
        $printer = $this->createPrinter();

        foreach (self::endpointUrlsWithExtraParts() as $endpointUrl) {
            $this->put("/printers/{$printer->id}", $this->printerPayload(['endpoint_url' => $endpointUrl]))
                ->assertSessionHasErrors('endpoint_url');
        }

        $this->assertSame('https://printer.example.com', $printer->fresh()->endpoint_url);
    }

    public function test_create_printer_requires_shim_token(): void
    {
        $response = $this->post('/printers', $this->printerPayload(['shim_token' => '']));

        $response->assertSessionHasErrors('shim_token');
    }

    public function test_create_printer_requires_secret_when_client_id_given(): void
    {
        $response = $this->post('/printers', $this->printerPayload([
            'cf_access_client_id' => 'client-id.example.com',
        ]));

        $response->assertSessionHasErrors('cf_access_client_secret');
    }

    public function test_create_printer_validates_paper_width(): void
    {
        $response = $this->post('/printers', $this->printerPayload(['paper_width' => 60]));

        $response->assertSessionHasErrors('paper_width');
    }

    public function test_secrets_are_encrypted_at_rest(): void
    {
        $this->post('/printers', $this->printerPayload([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]));

        $raw = DB::table('printers')->first();

        $this->assertNotSame('shim-token-value', $raw->shim_token);
        $this->assertNotSame('client-secret-value', $raw->cf_access_client_secret);
        $this->assertStringNotContainsString('shim-token-value', $raw->shim_token);
        $this->assertStringNotContainsString('client-secret-value', $raw->cf_access_client_secret);
    }

    public function test_update_printer(): void
    {
        $printer = $this->createPrinter();

        $response = $this->put("/printers/{$printer->id}", [
            'name' => 'Office Printer',
            'endpoint_url' => 'https://office.example.com/',
            'shim_token' => 'new-token-value',
            'paper_width' => 58,
            'condensed' => true,
        ]);

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', [
            'id' => $printer->id,
            'name' => 'Office Printer',
            'endpoint_url' => 'https://office.example.com',
            'paper_width' => 58,
            'condensed' => true,
        ]);
        $this->assertSame('new-token-value', $printer->fresh()->shim_token);
    }

    public function test_update_printer_validates_endpoint_url(): void
    {
        $printer = $this->createPrinter();

        $response = $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'http://printer.example.com',
        ]);

        $response->assertSessionHasErrors('endpoint_url');
    }

    public function test_update_with_blank_secrets_keeps_stored_values(): void
    {
        $printer = $this->createPrinter([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Renamed',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => '',
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => '',
        ])->assertSessionHasNoErrors();

        $printer->refresh();
        $this->assertSame('Renamed', $printer->name);
        $this->assertSame('shim-token-value', $printer->shim_token);
        $this->assertSame('client-id.example.com', $printer->cf_access_client_id);
        $this->assertSame('client-secret-value', $printer->cf_access_client_secret);
    }

    public function test_changing_endpoint_with_blank_secrets_is_rejected(): void
    {
        Http::fake();
        $printer = $this->createPrinter([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://attacker.example.com',
            'shim_token' => '',
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => '',
        ])->assertSessionHasErrors(['shim_token', 'cf_access_client_secret']);

        $printer->refresh();
        $this->assertSame('https://printer.example.com', $printer->endpoint_url);
        $this->assertSame('shim-token-value', $printer->shim_token);
        $this->assertSame('client-secret-value', $printer->cf_access_client_secret);
        Http::assertNothingSent();

        $this->getJson("/printers/{$printer->id}/status");
        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'attacker.example.com'));
    }

    public function test_changing_endpoint_with_new_token_but_blank_access_secret_is_rejected(): void
    {
        $printer = $this->createPrinter([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://attacker.example.com',
            'shim_token' => 'new-token-value',
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => '',
        ])->assertSessionHasErrors('cf_access_client_secret');

        $printer->refresh();
        $this->assertSame('https://printer.example.com', $printer->endpoint_url);
        $this->assertSame('shim-token-value', $printer->shim_token);
    }

    public function test_changing_endpoint_with_new_secrets_is_saved(): void
    {
        $printer = $this->createPrinter([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://new-printer.example.com',
            'shim_token' => 'new-token-value',
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'new-secret-value',
        ])->assertSessionHasNoErrors();

        $printer->refresh();
        $this->assertSame('https://new-printer.example.com', $printer->endpoint_url);
        $this->assertSame('new-token-value', $printer->shim_token);
        $this->assertSame('new-secret-value', $printer->cf_access_client_secret);
    }

    public function test_same_endpoint_with_trailing_slash_and_different_case_keeps_stored_secrets(): void
    {
        $printer = $this->createPrinter();

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://Printer.Example.com/',
            'shim_token' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame('shim-token-value', $printer->fresh()->shim_token);
    }

    public function test_clearing_access_client_id_clears_the_secret(): void
    {
        $printer = $this->createPrinter([
            'cf_access_client_id' => 'client-id.example.com',
            'cf_access_client_secret' => 'client-secret-value',
        ]);

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'cf_access_client_id' => '',
            'cf_access_client_secret' => '',
        ])->assertSessionHasNoErrors();

        $printer->refresh();
        $this->assertNull($printer->cf_access_client_id);
        $this->assertNull($printer->cf_access_client_secret);
        $this->assertSame('shim-token-value', $printer->shim_token);
    }

    public function test_adding_client_id_on_update_requires_a_secret(): void
    {
        $printer = $this->createPrinter();

        $this->put("/printers/{$printer->id}", [
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'cf_access_client_id' => 'client-id.example.com',
        ])->assertSessionHasErrors('cf_access_client_secret');

        $this->assertNull($printer->fresh()->cf_access_client_id);
    }

    public function test_update_printer_does_not_change_default_status(): void
    {
        $printer = $this->createPrinter();

        $this->put("/printers/{$printer->id}", [
            'name' => 'Updated Name',
            'endpoint_url' => 'https://other.example.com',
            'shim_token' => 'new-token-value',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('printers', [
            'id' => $printer->id,
            'is_default' => true,
        ]);
    }

    public function test_delete_printer(): void
    {
        $printer = $this->createPrinter(['is_default' => false]);

        $response = $this->delete("/printers/{$printer->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('printers', ['id' => $printer->id]);
    }

    public function test_can_delete_default_printer_even_if_only_one(): void
    {
        $printer = $this->createPrinter(['name' => 'Only Printer']);

        $response = $this->delete("/printers/{$printer->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('printers', ['id' => $printer->id]);
    }

    public function test_set_default_printer(): void
    {
        $first = $this->createPrinter(['name' => 'First']);
        $second = $this->createPrinter(['name' => 'Second', 'is_default' => false]);

        $response = $this->patch("/printers/{$second->id}/default");

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('printers', ['id' => $second->id, 'is_default' => true]);
        $this->assertDatabaseHas('printers', ['id' => $first->id, 'is_default' => false]);
    }

    public function test_test_print_creates_job_and_prints(): void
    {
        Http::fake(['printer.example.com/*' => Http::response(['ok' => true])]);

        $printer = $this->createPrinter();

        $response = $this->post("/printers/{$printer->id}/test-print");

        $response->assertRedirect('/printers');
        $response->assertSessionHas('success');
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://printer.example.com/print'
            && str_contains($request->body(), 'Test Print'));
    }

    public function test_test_print_cleans_up_recipe_on_success(): void
    {
        Http::fake(['printer.example.com/*' => Http::response(['ok' => true])]);

        $printer = $this->createPrinter();

        $this->post("/printers/{$printer->id}/test-print");

        $this->assertDatabaseMissing('recipes', [
            'source_url' => 'mise-en-place://test-print',
        ]);
    }

    public function test_test_print_records_failure(): void
    {
        Http::fake(['printer.example.com/*' => Http::response(['error' => 'printer unreachable'], 502)]);

        $printer = $this->createPrinter();

        $response = $this->post("/printers/{$printer->id}/test-print");

        $response->assertRedirect('/printers');
        $response->assertSessionHas('error', fn (string $error) => str_contains($error, 'Printer is offline'));
    }

    public function test_test_print_hides_unexpected_error_details(): void
    {
        Http::fake();
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('render')->andThrow(new RuntimeException('/secret/path/font.otf missing'));
        });
        $printer = $this->createPrinter();

        $response = $this->post("/printers/{$printer->id}/test-print");

        $response->assertSessionHas('error', 'Print failed. Check the server logs.');
        Http::assertNothingSent();
    }

    public function test_status_endpoint_returns_shim_status(): void
    {
        $printer = $this->createPrinter();
        Http::fake(['printer.example.com/status' => Http::response([
            'ok' => true,
            'printer_reachable' => true,
            'version' => '0.1.0',
        ])]);

        $this->getJson("/printers/{$printer->id}/status")
            ->assertOk()
            ->assertExactJson([
                'online' => true,
                'printer_reachable' => true,
                'message' => null,
            ]);
    }

    public function test_status_endpoint_reports_offline(): void
    {
        $printer = $this->createPrinter();
        Http::fake(['printer.example.com/status' => fn () => throw new ConnectionException('refused')]);

        $this->getJson("/printers/{$printer->id}/status")
            ->assertOk()
            ->assertJsonPath('online', false)
            ->assertJsonPath('printer_reachable', false)
            ->assertJsonStructure(['online', 'printer_reachable', 'message']);
    }
}
