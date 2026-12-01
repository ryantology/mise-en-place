<?php

namespace App\Console\Commands;

use App\Models\Recipe;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('recipes:import-sqlite {path : Path to the old SQLite database file} {--dry-run : Report counts without writing anything}')]
#[Description('Copy recipes from an old SQLite database into the current database')]
class ImportRecipesFromSqlite extends Command
{
    private const SOURCE_CONNECTION = 'recipe_import_source';

    private const TEST_PRINT_SOURCE_URL = 'mise-en-place://test-print';

    /**
     * @var list<string>
     */
    private const COPIED_COLUMNS = [
        'title', 'source_url', 'servings', 'prep_time', 'cook_time', 'original_html', 'raw_text',
        'parsed_data', 'shopping_list', 'mise_en_place', 'cooking_steps', 'created_at', 'updated_at',
    ];

    /**
     * @var list<string>
     */
    private const JSON_COLUMNS = ['parsed_data', 'shopping_list', 'mise_en_place', 'cooking_steps'];

    public function handle(): int
    {
        $path = $this->argument('path');

        if (! is_file($path)) {
            $this->error('SQLite file not found: '.$path);

            return self::FAILURE;
        }

        config(['database.connections.'.self::SOURCE_CONNECTION => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        $dryRun = (bool) $this->option('dry-run');
        $imported = 0;
        $skipped = 0;
        $acceptedKeys = [];

        foreach (DB::connection(self::SOURCE_CONNECTION)->table('recipes')->orderBy('id')->cursor() as $row) {
            $duplicateKey = $this->duplicateKey($row);

            if ($row->source_url === self::TEST_PRINT_SOURCE_URL
                || isset($acceptedKeys[$duplicateKey])
                || $this->alreadyImported($row)) {
                $skipped++;

                continue;
            }

            $acceptedKeys[$duplicateKey] = true;
            $imported++;

            if (! $dryRun) {
                $this->importRow($row);
            }
        }

        DB::purge(self::SOURCE_CONNECTION);

        $this->info(($dryRun ? 'Would import ' : 'Imported ').$imported.' recipes, skipped '.$skipped.'.');

        return self::SUCCESS;
    }

    /**
     * Identify a recipe the way alreadyImported() does, so a dry run skips
     * repeated source rows just as a real run would.
     */
    private function duplicateKey(object $row): string
    {
        return $row->source_url === null
            ? 'title:'.$row->title
            : 'url:'.$row->source_url;
    }

    private function alreadyImported(object $row): bool
    {
        $query = Recipe::query();

        if ($row->source_url === null) {
            $query->whereNull('source_url')->where('title', $row->title);
        } else {
            $query->where('source_url', $row->source_url);
        }

        return $query->exists();
    }

    private function importRow(object $row): void
    {
        $attributes = [];

        foreach (self::COPIED_COLUMNS as $column) {
            $value = $row->{$column} ?? null;

            if ($value !== null && in_array($column, self::JSON_COLUMNS, true)) {
                $value = json_decode($value, true);
            }

            $attributes[$column] = $value;
        }

        (new Recipe)->forceFill($attributes)->save();
    }
}
