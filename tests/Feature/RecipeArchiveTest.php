<?php

namespace Tests\Feature;

use App\Models\Recipe;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecipeArchiveTest extends TestCase
{
    use RefreshDatabase;

    private string $sourcePath;

    private string $exportPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourcePath = tempnam(sys_get_temp_dir(), 'recipes-source-').'.sqlite';
        touch($this->sourcePath);
        $this->exportPath = tempnam(sys_get_temp_dir(), 'recipes-export-').'.json';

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
        @unlink($this->exportPath);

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

    /**
     * Export the old SQLite fixture to JSON, the way a move to a new host starts.
     */
    private function exportSource(): void
    {
        $this->artisan('recipes:export', ['path' => $this->exportPath, '--from' => $this->sourcePath])
            ->assertSuccessful();
    }

    public function test_export_then_import_keeps_all_parsed_fields_but_not_page_html(): void
    {
        $this->insertSourceRecipe(['title' => '麻婆豆腐 Mapo Tofu']);
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('Imported 1')
            ->assertSuccessful();

        $recipe = Recipe::firstWhere('source_url', 'https://example.com/tomato-soup');

        $this->assertSame('麻婆豆腐 Mapo Tofu', $recipe->title);
        $this->assertSame('4', $recipe->servings);
        $this->assertSame('10 minutes', $recipe->prep_time);
        $this->assertSame('30 minutes', $recipe->cook_time);
        $this->assertNull($recipe->original_html);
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
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath, '--dry-run' => true])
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
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath, '--dry-run' => true])
            ->expectsOutputToContain('Would import 3 recipes, skipped 2')
            ->assertSuccessful();

        $this->assertSame(0, Recipe::count());

        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('Imported 3 recipes, skipped 2')
            ->assertSuccessful();
    }

    public function test_running_twice_does_not_duplicate(): void
    {
        $this->insertSourceRecipe();
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath])->assertSuccessful();
        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('Imported 0 recipes, skipped 1')
            ->assertSuccessful();

        $this->assertSame(1, Recipe::count());
    }

    public function test_skips_leftover_test_print_recipes(): void
    {
        $this->insertSourceRecipe(['title' => 'Test Print', 'source_url' => 'mise-en-place://test-print']);
        $this->insertSourceRecipe();
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath])->assertSuccessful();

        $this->assertSame(['Tomato Soup'], Recipe::pluck('title')->all());
    }

    public function test_missing_sqlite_file_fails_with_clear_message(): void
    {
        $this->artisan('recipes:export', ['path' => $this->exportPath, '--from' => '/nonexistent/recipes.sqlite'])
            ->expectsOutputToContain('SQLite file not found')
            ->assertFailed();
    }

    public function test_import_rejects_a_file_that_is_not_an_export(): void
    {
        file_put_contents($this->exportPath, json_encode(['recipes' => [['title' => 'Soup']]]));

        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('not a Mise En Place recipe export')
            ->assertFailed();

        $this->assertSame(0, Recipe::count());
    }

    public function test_import_rejects_an_export_with_a_recipe_missing_its_title_and_writes_nothing(): void
    {
        $this->insertSourceRecipe();
        $this->exportSource();
        $archive = json_decode(file_get_contents($this->exportPath), true);
        $archive['recipes'][] = ['title' => ' ', 'source_url' => 'https://example.com/blank'];
        file_put_contents($this->exportPath, json_encode($archive));

        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('Recipe 2 in the export has no title')
            ->assertFailed();

        $this->assertSame(0, Recipe::count());
    }

    public function test_admin_can_download_an_export_that_imports_elsewhere(): void
    {
        Recipe::create(['title' => 'Bread', 'source_url' => 'https://example.com/bread']);

        $response = $this->actingAs(User::factory()->admin()->withPasskey()->create())->get('/recipes/export');

        $response->assertOk();
        $response->assertDownload();
        file_put_contents($this->exportPath, $response->streamedContent());

        Recipe::query()->delete();

        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('Imported 1 recipes')
            ->assertSuccessful();
        $this->assertSame(['Bread'], Recipe::pluck('title')->all());
    }

    public function test_admin_can_upload_an_export_to_import_recipes(): void
    {
        $this->insertSourceRecipe();
        $this->insertSourceRecipe(['title' => 'Bread', 'source_url' => 'https://example.com/bread']);
        $this->exportSource();
        Recipe::create(['title' => 'Bread', 'source_url' => 'https://example.com/bread']);

        $this->actingAs(User::factory()->admin()->withPasskey()->create())
            ->post('/recipes/import', ['file' => new UploadedFile($this->exportPath, 'recipes.json', 'application/json', null, true)])
            ->assertRedirect('/recipes')
            ->assertSessionHas('success', 'Imported 1 recipes. Skipped 1 already here.');

        $this->assertSame(2, Recipe::count());
    }

    public function test_uploading_a_file_that_is_not_an_export_shows_an_error(): void
    {
        file_put_contents($this->exportPath, 'not json');

        $this->actingAs(User::factory()->admin()->withPasskey()->create())
            ->from('/recipes')
            ->post('/recipes/import', ['file' => new UploadedFile($this->exportPath, 'recipes.json', 'application/json', null, true)])
            ->assertRedirect('/recipes')
            ->assertSessionHas('error', 'This is not a Mise En Place recipe export.');

        $this->assertSame(0, Recipe::count());
    }

    public function test_title_with_surrounding_spaces_is_not_duplicated_on_reimport(): void
    {
        $this->insertSourceRecipe(['title' => '  Notes  ', 'source_url' => null]);
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath])->assertSuccessful();
        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('Imported 0 recipes, skipped 1')
            ->assertSuccessful();

        $this->assertSame(['Notes'], Recipe::pluck('title')->all());
    }

    public function test_imports_source_urls_longer_than_255_characters(): void
    {
        $longUrl = 'https://example.com/'.str_repeat('a', 300);
        $this->insertSourceRecipe(['source_url' => $longUrl]);
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath])->assertSuccessful();

        $this->assertSame($longUrl, Recipe::sole()->source_url);
    }

    public function test_padded_title_already_in_the_destination_is_not_duplicated(): void
    {
        Recipe::create(['title' => '  Notes  ', 'source_url' => null]);
        Recipe::create(['title' => "\tList\n", 'source_url' => null]);
        $this->insertSourceRecipe(['title' => '  Notes  ', 'source_url' => null]);
        $this->insertSourceRecipe(['title' => 'List', 'source_url' => null]);
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath])
            ->expectsOutputToContain('Imported 0 recipes, skipped 2')
            ->assertSuccessful();

        $this->assertSame(2, Recipe::count());
    }

    public function test_export_from_a_database_without_metadata_columns_reads_them_from_parsed_data(): void
    {
        $connection = DB::connection('recipe_source_fixture');
        $connection->statement('drop table recipes');
        $connection->statement('create table recipes (
            id integer primary key autoincrement, title varchar not null, source_url varchar,
            original_html text, raw_text text, parsed_data text, shopping_list text,
            mise_en_place text, cooking_steps text, created_at datetime, updated_at datetime
        )');
        $connection->table('recipes')->insert([
            'title' => 'Stew',
            'source_url' => 'https://example.com/stew',
            'parsed_data' => json_encode(['servings' => 6, 'prep_time' => '20 minutes', 'cook_time' => '2 hours']),
        ]);
        $this->exportSource();

        $this->artisan('recipes:import', ['path' => $this->exportPath])->assertSuccessful();

        $recipe = Recipe::sole();
        $this->assertSame('6', $recipe->servings);
        $this->assertSame('20 minutes', $recipe->prep_time);
        $this->assertSame('2 hours', $recipe->cook_time);
    }

    public function test_non_admins_cannot_export_or_import(): void
    {
        $member = User::factory()->withPasskey()->create();
        file_put_contents($this->exportPath, '{}');

        $this->actingAs($member)->get('/recipes/export')->assertForbidden();
        $this->actingAs($member)
            ->post('/recipes/import', ['file' => new UploadedFile($this->exportPath, 'recipes.json', 'application/json', null, true)])
            ->assertForbidden();
    }
}
