<?php

namespace Tests\Feature;

use App\Models\Recipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportRecipesFromSqliteTest extends TestCase
{
    use RefreshDatabase;

    private string $sourcePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourcePath = tempnam(sys_get_temp_dir(), 'recipes-source-').'.sqlite';
        touch($this->sourcePath);

        config(['database.connections.recipe_source_fixture' => [
            'driver' => 'sqlite',
            'database' => $this->sourcePath,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        DB::connection('recipe_source_fixture')->statement('create table recipes (
            id integer primary key autoincrement,
            title varchar not null,
            source_url varchar,
            servings varchar,
            prep_time varchar,
            cook_time varchar,
            original_html text,
            raw_text text,
            parsed_data text,
            shopping_list text,
            mise_en_place text,
            cooking_steps text,
            created_at datetime,
            updated_at datetime
        )');
    }

    protected function tearDown(): void
    {
        DB::purge('recipe_source_fixture');
        @unlink($this->sourcePath);

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertSourceRecipe(array $overrides = []): void
    {
        DB::connection('recipe_source_fixture')->table('recipes')->insert(array_merge([
            'title' => 'Tomato Soup',
            'source_url' => 'https://example.com/tomato-soup',
            'servings' => '4',
            'prep_time' => '10 minutes',
            'cook_time' => '30 minutes',
            'original_html' => '<html>soup</html>',
            'raw_text' => 'soup text',
            'parsed_data' => json_encode(['servings' => '4']),
            'shopping_list' => json_encode([['category' => 'Produce', 'items' => ['Tomatoes']]]),
            'mise_en_place' => json_encode([['name' => 'Dry', 'items' => ['Salt']]]),
            'cooking_steps' => json_encode([['step' => 1, 'text' => 'Simmer']]),
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ], $overrides));
    }

    public function test_imports_recipes_with_all_parsed_fields(): void
    {
        $this->insertSourceRecipe();

        $this->artisan('recipes:import-sqlite', ['path' => $this->sourcePath])
            ->expectsOutputToContain('Imported 1')
            ->assertSuccessful();

        $recipe = Recipe::firstWhere('source_url', 'https://example.com/tomato-soup');

        $this->assertSame('Tomato Soup', $recipe->title);
        $this->assertSame('4', $recipe->servings);
        $this->assertSame('10 minutes', $recipe->prep_time);
        $this->assertSame('30 minutes', $recipe->cook_time);
        $this->assertSame('<html>soup</html>', $recipe->original_html);
        $this->assertSame('soup text', $recipe->raw_text);
        $this->assertSame(['servings' => '4'], $recipe->parsed_data);
        $this->assertSame('Tomatoes', $recipe->shopping_list[0]['items'][0]);
        $this->assertSame('Salt', $recipe->mise_en_place[0]['items'][0]);
        $this->assertSame('Simmer', $recipe->cooking_steps[0]['text']);
        $this->assertSame('2026-01-02 03:04:05', $recipe->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-03 04:05:06', $recipe->updated_at->format('Y-m-d H:i:s'));
    }

    public function test_dry_run_reports_counts_and_writes_nothing(): void
    {
        $this->insertSourceRecipe();
        $this->insertSourceRecipe(['title' => 'Bread', 'source_url' => 'https://example.com/bread']);

        $this->artisan('recipes:import-sqlite', ['path' => $this->sourcePath, '--dry-run' => true])
            ->expectsOutputToContain('Would import 2')
            ->assertSuccessful();

        $this->assertSame(0, Recipe::count());
    }

    public function test_dry_run_counts_duplicate_source_rows_like_a_real_run(): void
    {
        $this->insertSourceRecipe();
        $this->insertSourceRecipe();
        $this->insertSourceRecipe(['title' => 'Notes', 'source_url' => null]);
        $this->insertSourceRecipe(['title' => 'Notes', 'source_url' => null]);
        $this->insertSourceRecipe(['title' => 'Other Notes', 'source_url' => null]);

        $this->artisan('recipes:import-sqlite', ['path' => $this->sourcePath, '--dry-run' => true])
            ->expectsOutputToContain('Would import 3 recipes, skipped 2')
            ->assertSuccessful();

        $this->assertSame(0, Recipe::count());

        $this->artisan('recipes:import-sqlite', ['path' => $this->sourcePath])
            ->expectsOutputToContain('Imported 3 recipes, skipped 2')
            ->assertSuccessful();
    }

    public function test_running_twice_does_not_duplicate(): void
    {
        $this->insertSourceRecipe();

        $this->artisan('recipes:import-sqlite', ['path' => $this->sourcePath])->assertSuccessful();
        $this->artisan('recipes:import-sqlite', ['path' => $this->sourcePath])
            ->expectsOutputToContain('Imported 0 recipes, skipped 1')
            ->assertSuccessful();

        $this->assertSame(1, Recipe::count());
    }

    public function test_skips_leftover_test_print_recipes(): void
    {
        $this->insertSourceRecipe(['title' => 'Test Print', 'source_url' => 'mise-en-place://test-print']);
        $this->insertSourceRecipe();

        $this->artisan('recipes:import-sqlite', ['path' => $this->sourcePath])->assertSuccessful();

        $this->assertSame(['Tomato Soup'], Recipe::pluck('title')->all());
    }

    public function test_missing_file_fails_with_clear_message(): void
    {
        $this->artisan('recipes:import-sqlite', ['path' => '/nonexistent/recipes.sqlite'])
            ->expectsOutputToContain('SQLite file not found')
            ->assertFailed();

        $this->assertSame(0, Recipe::count());
    }
}
