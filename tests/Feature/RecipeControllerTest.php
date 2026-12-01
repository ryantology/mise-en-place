<?php

namespace Tests\Feature;

use App\Exceptions\RecipeRefusedException;
use App\Models\Printer;
use App\Models\Recipe;
use App\Services\ReceiptFormatterService;
use App\Services\RecipeParserService;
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

    public function test_reparse_shows_refusal_message_and_keeps_recipe_unchanged(): void
    {
        $recipe = Recipe::create([
            'title' => 'Original Title',
            'source_url' => 'https://example.com',
            'raw_text' => 'Some recipe text',
        ]);

        $this->mock(RecipeParserService::class, function ($mock) {
            $mock->shouldReceive('parse')->once()->andThrow(new RecipeRefusedException);
        });

        $response = $this->post("/recipes/{$recipe->id}/reparse");

        $response->assertRedirect();
        $response->assertSessionHas('error', fn (string $error) => str_contains($error, 'declined'));
        $this->assertEquals('Original Title', $recipe->fresh()->title);
    }

    public function test_print_sends_to_default_printer(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printToNetwork')->once();
        });

        $printer = Printer::create([
            'name' => 'Test Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Print Me',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('print_jobs', [
            'recipe_id' => $recipe->id,
            'printer_id' => $printer->id,
            'status' => 'completed',
            'section' => 'all',
        ]);
    }

    public function test_print_fails_without_printer(): void
    {
        $recipe = Recipe::create([
            'title' => 'No Printer',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    public function test_print_records_failure_on_error(): void
    {
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('printToNetwork')
                ->once()
                ->andThrow(new \Exception('Connection refused'));
        });

        Printer::create([
            'name' => 'Test Printer',
            'ip_address' => '192.168.1.50',
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Print Me',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('print_jobs', [
            'recipe_id' => $recipe->id,
            'status' => 'failed',
        ]);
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
