<?php

namespace Tests\Feature;

use Anthropic\Core\Exceptions\APIStatusException;
use App\Exceptions\RecipeRefusedException;
use App\Models\Printer;
use App\Models\Recipe;
use App\Models\User;
use App\Services\ReceiptFormatterService;
use App\Services\RecipeParserService;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RecipeControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->withPasskey()->create());
    }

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

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function apiErrorProvider(): array
    {
        return [
            'low credit balance' => [400, 'Your credit balance is too low to access the Anthropic API.', 'credit balance is too low'],
            'invalid api key' => [401, 'invalid x-api-key', 'API key is invalid'],
            'rate limited' => [429, 'Number of request tokens has exceeded your rate limit.', 'rate limit has been reached'],
            'other bad request' => [400, 'messages: field required', 'Failed to parse the recipe'],
            'server error' => [500, 'Internal server error', 'Failed to parse the recipe'],
        ];
    }

    #[DataProvider('apiErrorProvider')]
    public function test_reparse_shows_specific_message_for_api_errors(int $status, string $apiMessage, string $expectedText): void
    {
        $recipe = Recipe::create([
            'title' => 'Original Title',
            'source_url' => 'https://example.com',
            'raw_text' => 'Some recipe text',
        ]);

        $exception = APIStatusException::from(
            request: new Request('POST', 'https://api.anthropic.com/v1/messages'),
            response: new Response($status, ['Content-Type' => 'application/json'], json_encode([
                'type' => 'error',
                'error' => ['type' => 'api_error', 'message' => $apiMessage],
            ])),
        );

        $this->mock(RecipeParserService::class, function ($mock) use ($exception) {
            $mock->shouldReceive('parse')->once()->andThrow($exception);
        });

        $response = $this->post("/recipes/{$recipe->id}/reparse");

        $response->assertRedirect();
        $response->assertSessionHas('error', fn (string $error) => str_contains($error, $expectedText));
    }

    public function test_print_sends_to_default_printer(): void
    {
        Http::fake(['printer.example.com/*' => Http::response(['ok' => true])]);

        $printer = Printer::create([
            'name' => 'Test Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'shim-token-value',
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
        Http::fake(['printer.example.com/*' => Http::failedConnection()]);

        Printer::create([
            'name' => 'Test Printer',
            'endpoint_url' => 'https://printer.example.com',
            'shim_token' => 'shim-token-value',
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

    public function test_print_sends_rendered_receipt_to_shim(): void
    {
        Http::fake(['receipt-printer.example.com/*' => Http::response(['ok' => true])]);

        Printer::create([
            'name' => 'Narrow Printer',
            'endpoint_url' => 'https://receipt-printer.example.com',
            'shim_token' => 'shim-token-value',
            'paper_width' => 58,
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Print Me',
            'source_url' => 'https://example.com',
            'cooking_steps' => [['step' => 1, 'instruction' => 'Boil water.']],
        ]);
        $expectedReceipt = (new ReceiptFormatterService)->render($recipe, 30);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertSessionHas('success');
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://receipt-printer.example.com/print'
            && $request->body() === $expectedReceipt);
        $this->assertDatabaseHas('print_jobs', [
            'recipe_id' => $recipe->id,
            'status' => 'completed',
        ]);
    }

    public function test_print_failure_shows_shim_message(): void
    {
        Http::fake(['receipt-printer.example.com/*' => Http::response(['error' => 'printer unreachable'], 502)]);

        Printer::create([
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://receipt-printer.example.com',
            'shim_token' => 'shim-token-value',
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Print Me',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertSessionHas('error', fn (string $error) => str_contains($error, 'Printer is offline'));
        $this->assertDatabaseHas('print_jobs', [
            'recipe_id' => $recipe->id,
            'status' => 'failed',
            'error_message' => 'Printer is offline',
        ]);
    }

    public function test_print_hides_unexpected_error_details(): void
    {
        Http::fake();
        $this->mock(ReceiptFormatterService::class, function ($mock) {
            $mock->shouldReceive('render')->andThrow(new RuntimeException('/secret/path/font.otf missing'));
        });
        Printer::create([
            'name' => 'Kitchen Printer',
            'endpoint_url' => 'https://receipt-printer.example.com',
            'shim_token' => 'shim-token-value',
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Print Me',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertSessionHas('error', 'Print failed. Check the server logs.');
        $printJob = $recipe->printJobs()->sole();
        $this->assertSame('failed', $printJob->status->value);
        $this->assertStringNotContainsString('/secret/path', (string) $printJob->error_message);
        Http::assertNothingSent();
    }

    public function test_print_with_legacy_printer_fails_without_contacting_shim(): void
    {
        Http::fake();

        Printer::create([
            'name' => 'Legacy Printer',
            'endpoint_url' => null,
            'shim_token' => null,
            'is_default' => true,
        ]);
        $recipe = Recipe::create([
            'title' => 'Print Me',
            'source_url' => 'https://example.com',
        ]);

        $response = $this->post("/recipes/{$recipe->id}/print");

        $response->assertSessionHas('error', fn (string $error) => str_contains($error, 'missing its print shim settings'));
        $this->assertDatabaseHas('print_jobs', [
            'recipe_id' => $recipe->id,
            'status' => 'failed',
        ]);
        Http::assertNothingSent();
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
