<?php

namespace Tests\Feature;

use App\Models\Printer;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withPasskey()->create());
    }

    public function test_home_page_loads_with_recipe_and_printer_data(): void
    {
        Recipe::create([
            'title' => 'Pasta Carbonara',
            'source_url' => 'https://example.com/carbonara',
        ]);

        Printer::create([
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'shim-token-value',
            'paper_width' => 80,
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Home')
            ->has('recentRecipes', 1)
            ->where('recipeCount', 1)
            ->where('printerCount', 1)
            ->where('recentRecipes.0.title', 'Pasta Carbonara')
        );
    }

    public function test_home_page_loads_with_empty_state(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Home')
            ->has('recentRecipes', 0)
            ->where('recipeCount', 0)
            ->where('printerCount', 0)
        );
    }

    public function test_home_page_limits_recent_recipes_to_five(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            Recipe::create([
                'title' => "Recipe {$i}",
                'source_url' => "https://example.com/recipe-{$i}",
            ]);
        }

        $response = $this->get('/');

        $response->assertInertia(fn ($page) => $page
            ->has('recentRecipes', 5)
            ->where('recipeCount', 7)
        );
    }

    public function test_recent_recipes_are_ordered_newest_first(): void
    {
        $old = Recipe::create([
            'title' => 'Old Recipe',
            'source_url' => 'https://example.com/old',
        ]);
        $old->forceFill(['created_at' => now()->subDays(5)])->save();

        $new = Recipe::create([
            'title' => 'New Recipe',
            'source_url' => 'https://example.com/new',
        ]);

        $response = $this->get('/');

        $response->assertInertia(fn ($page) => $page
            ->where('recentRecipes.0.title', 'New Recipe')
            ->where('recentRecipes.1.title', 'Old Recipe')
        );
    }
}
