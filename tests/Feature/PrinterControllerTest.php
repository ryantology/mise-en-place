<?php

namespace Tests\Feature;

use App\Events\PrintJobCreated;
use App\Models\PrintAgent;
use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PrinterControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_printers_page_loads(): void
    {
        $response = $this->get('/printers');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('Printers/Index'));
    }

    public function test_printers_page_shows_agents(): void
    {
        $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->component('Printers/Index')
            ->has('printers', 1)
            ->where('printers.0.name', 'Kitchen Pi')
            ->where('printers.0.is_default', true)
        );
    }

    public function test_printers_page_includes_recent_jobs(): void
    {
        $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);
        $recipe = Recipe::create([
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com',
            'shopping_list' => [],
            'mise_en_place' => [],
            'cooking_steps' => [],
        ]);
        $agent->printJobs()->create([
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

    public function test_printers_page_shows_online_status(): void
    {
        PrintAgent::create([
            'name' => 'Online Pi',
            'is_default' => true,
            'last_seen_at' => now(),
        ]);
        PrintAgent::create([
            'name' => 'Offline Pi',
            'last_seen_at' => now()->subMinutes(5),
        ]);

        $response = $this->get('/printers');

        $response->assertInertia(fn ($page) => $page
            ->where('printers.0.is_online', true)
            ->where('printers.1.is_online', false)
        );
    }

    public function test_create_printer(): void
    {
        $response = $this->post('/printers', ['name' => 'Kitchen Pi']);

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('print_agents', ['name' => 'Kitchen Pi']);
    }

    public function test_create_printer_returns_token(): void
    {
        $response = $this->post('/printers', ['name' => 'Kitchen Pi']);

        $response->assertSessionHas('created_printer');
        $printer = session('created_printer');
        $this->assertNotEmpty($printer['api_token']);
        $this->assertNotEmpty($printer['id']);
    }

    public function test_first_printer_is_default(): void
    {
        $this->post('/printers', ['name' => 'First']);

        $this->assertDatabaseHas('print_agents', [
            'name' => 'First',
            'is_default' => true,
        ]);
    }

    public function test_second_printer_is_not_default(): void
    {
        PrintAgent::create(['name' => 'First', 'is_default' => true]);

        $this->post('/printers', ['name' => 'Second']);

        $this->assertDatabaseHas('print_agents', [
            'name' => 'Second',
            'is_default' => false,
        ]);
    }

    public function test_create_printer_requires_name(): void
    {
        $response = $this->post('/printers', ['name' => '']);

        $response->assertSessionHasErrors('name');
    }

    public function test_delete_printer(): void
    {
        $agent = PrintAgent::create(['name' => 'Kitchen Pi']);

        $response = $this->delete("/printers/{$agent->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('print_agents', ['id' => $agent->id]);
    }

    public function test_can_delete_default_printer_even_if_only_one(): void
    {
        $agent = PrintAgent::create(['name' => 'Only Printer', 'is_default' => true]);

        $response = $this->delete("/printers/{$agent->id}");

        $response->assertRedirect('/printers');
        $this->assertDatabaseMissing('print_agents', ['id' => $agent->id]);
    }

    public function test_set_default_printer(): void
    {
        $first = PrintAgent::create(['name' => 'First', 'is_default' => true]);
        $second = PrintAgent::create(['name' => 'Second', 'is_default' => false]);

        $response = $this->patch("/printers/{$second->id}/default");

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('print_agents', ['id' => $second->id, 'is_default' => true]);
        $this->assertDatabaseHas('print_agents', ['id' => $first->id, 'is_default' => false]);
    }

    public function test_test_print_creates_job(): void
    {
        Event::fake([PrintJobCreated::class]);

        $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);

        $response = $this->post("/printers/{$agent->id}/test-print");

        $response->assertRedirect('/printers');
        $this->assertDatabaseHas('print_jobs', [
            'print_agent_id' => $agent->id,
            'status' => 'pending',
            'section' => 'all',
        ]);
        $this->assertDatabaseHas('recipes', [
            'source_url' => 'mise-en-place://test-print',
        ]);

        Event::assertDispatched(PrintJobCreated::class);
    }

    public function test_test_print_recipe_deleted_after_job_completes(): void
    {
        Event::fake([PrintJobCreated::class]);

        $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);
        $this->post("/printers/{$agent->id}/test-print");

        $job = $agent->printJobs()->first();
        $recipeId = $job->recipe_id;

        // Agent reports sent
        $this->withHeaders(['Authorization' => "Bearer {$agent->api_token}"])
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);

        // Recipe still exists while in progress
        $this->assertDatabaseHas('recipes', ['id' => $recipeId]);

        // Agent reports completed
        $this->withHeaders(['Authorization' => "Bearer {$agent->api_token}"])
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'completed']);

        // Test recipe cleaned up
        $this->assertDatabaseMissing('recipes', ['id' => $recipeId]);
    }

    public function test_real_recipe_not_deleted_after_job_completes(): void
    {
        $agent = PrintAgent::create(['name' => 'Kitchen Pi', 'is_default' => true]);
        $recipe = Recipe::create([
            'title' => 'Real Recipe',
            'source_url' => 'https://example.com/recipe',
            'shopping_list' => [],
            'mise_en_place' => [],
            'cooking_steps' => [],
        ]);
        $job = $recipe->printJobs()->create([
            'print_agent_id' => $agent->id,
            'status' => 'pending',
            'section' => 'all',
            'requested_at' => now(),
        ]);

        // Transition to sent, then completed
        $this->withHeaders(['Authorization' => "Bearer {$agent->api_token}"])
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'sent']);
        $this->withHeaders(['Authorization' => "Bearer {$agent->api_token}"])
            ->patchJson("/api/agent/jobs/{$job->id}", ['status' => 'completed']);

        // Real recipe NOT deleted
        $this->assertDatabaseHas('recipes', ['id' => $recipe->id]);
    }
}
