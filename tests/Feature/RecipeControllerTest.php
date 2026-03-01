<?php

namespace Tests\Feature;

use App\Models\PrintAgent;
use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecipeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_page_loads(): void
    {
        $response = $this->get('/recipes');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Recipes/Index')
            ->has('recipes')
        );
    }

    public function test_create_page_loads(): void
    {
        $response = $this->get('/recipes/create');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Recipes/Create'));
    }

    public function test_show_page_loads_with_recipe(): void
    {
        $recipe = Recipe::create([
            'title' => 'Test Recipe',
            'source_url' => 'https://example.com/recipe',
            'shopping_list' => ['pantry' => [['item' => 'flour', 'quantity' => '1 cup']]],
            'mise_en_place' => [['step' => 1, 'label' => 'Mix', 'dry' => [], 'wet' => []]],
            'cooking_steps' => [['step' => 1, 'instruction' => 'Mix it.']],
        ]);

        $response = $this->get("/recipes/{$recipe->id}");

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Recipes/Show')
            ->has('recipe')
            ->where('recipe.title', 'Test Recipe')
        );
    }

    public function test_store_validates_url_is_required(): void
    {
        $response = $this->post('/recipes', ['url' => '']);

        $response->assertSessionHasErrors('url');
    }

    public function test_store_validates_url_format(): void
    {
        $response = $this->post('/recipes', ['url' => 'not-a-url']);

        $response->assertSessionHasErrors('url');
    }

    public function test_destroy_deletes_recipe_and_redirects(): void
    {
        $recipe = Recipe::create([
            'title' => 'Delete Me',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->delete("/recipes/{$recipe->id}");

        $response->assertRedirect('/recipes');
        $this->assertDatabaseMissing('recipes', ['id' => $recipe->id]);
    }

    public function test_reparse_fails_without_raw_text(): void
    {
        $recipe = Recipe::create([
            'title' => 'No Raw Text',
            'source_url' => 'https://example.com',
            'raw_text' => null,
        ]);

        $response = $this->post("/recipes/{$recipe->id}/reparse");

        $response->assertRedirect();
        $response->assertSessionHas('error', 'No raw text available to re-parse.');
    }

    public function test_print_creates_pending_print_job(): void
    {
        $agent = PrintAgent::create(['name' => 'Test Printer', 'is_default' => true]);
        $recipe = Recipe::create([
            'title' => 'Print Me',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Print job queued.');
        $this->assertDatabaseHas('print_jobs', [
            'recipe_id' => $recipe->id,
            'print_agent_id' => $agent->id,
            'status' => 'pending',
            'section' => 'all',
        ]);
    }

    public function test_print_fails_without_agent(): void
    {
        $recipe = Recipe::create([
            'title' => 'No Printer',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    public function test_index_shows_recipes_in_list(): void
    {
        Recipe::create(['title' => 'Recipe A', 'source_url' => 'https://a.com']);
        Recipe::create(['title' => 'Recipe B', 'source_url' => 'https://b.com']);

        $response = $this->get('/recipes');

        $response->assertInertia(fn ($page) => $page
            ->has('recipes', 2)
        );
    }
}
