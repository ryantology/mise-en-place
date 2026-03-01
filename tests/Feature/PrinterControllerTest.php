<?php

namespace Tests\Feature;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
