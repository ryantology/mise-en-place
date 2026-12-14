<?php

namespace App\Services;

use App\Exceptions\InvalidRecipeArchiveException;
use App\Models\Recipe;
use Illuminate\Support\Facades\DB;

/**
 * Moves recipes between installs as a JSON archive.
 *
 * The scraped page HTML is left out: nothing reads it after a recipe is
 * saved (re-parsing uses raw_text), and it is most of the database's size.
 */
class RecipeArchive
{
    public const FORMAT = 'mise-en-place-recipes';

    public const VERSION = 1;

    private const TEST_PRINT_SOURCE_URL = 'mise-en-place://test-print';

    /**
     * @var list<string>
     */
    private const TEXT_FIELDS = [
        'title', 'source_url', 'servings', 'prep_time', 'cook_time', 'raw_text', 'created_at', 'updated_at',
    ];

    /**
     * @var list<string>
     */
    private const JSON_FIELDS = ['parsed_data', 'shopping_list', 'mise_en_place', 'cooking_steps'];

    /**
     * Columns added after the first release and backfilled from parsed_data.
     * Older databases lack them, so export reads them from parsed_data too.
     *
     * @var list<string>
     */
    private const PARSED_METADATA_FIELDS = ['servings', 'prep_time', 'cook_time'];

    /**
     * Build an archive from the recipes table on the given connection
     * (the app's own database when null).
     *
     * @return array{format: string, version: int, exported_at: string, recipes: list<array<string, mixed>>}
     */
    public function export(?string $connection = null): array
    {
        $recipes = [];

        foreach (DB::connection($connection)->table('recipes')->orderBy('id')->cursor() as $row) {
            if ($row->source_url === self::TEST_PRINT_SOURCE_URL) {
                continue;
            }

            $recipe = [];

            foreach (self::TEXT_FIELDS as $field) {
                $recipe[$field] = isset($row->{$field}) ? (string) $row->{$field} : null;
            }

            foreach (self::JSON_FIELDS as $field) {
                $value = $row->{$field} ?? null;
                $recipe[$field] = is_string($value) ? json_decode($value, true) : $value;
            }

            foreach (self::PARSED_METADATA_FIELDS as $field) {
                $parsedValue = $recipe['parsed_data'][$field] ?? null;

                if ($recipe[$field] === null && is_scalar($parsedValue)) {
                    $recipe[$field] = (string) $parsedValue;
                }
            }

            $recipes[] = $recipe;
        }

        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported_at' => now()->toIso8601String(),
            'recipes' => $recipes,
        ];
    }

    /**
     * Decode and validate archive JSON.
     *
     * @return array{recipes: list<array<string, mixed>>}
     *
     * @throws InvalidRecipeArchiveException
     */
    public function decode(string $json): array
    {
        $archive = json_decode($json, true);

        if (! is_array($archive) || ($archive['format'] ?? null) !== self::FORMAT) {
            throw new InvalidRecipeArchiveException('This is not a Mise En Place recipe export.');
        }

        if (($archive['version'] ?? null) !== self::VERSION) {
            throw new InvalidRecipeArchiveException('This export was made by a different version of Mise En Place.');
        }

        if (! is_array($archive['recipes'] ?? null) || ! array_is_list($archive['recipes'])) {
            throw new InvalidRecipeArchiveException('The export has no recipe list.');
        }

        foreach ($archive['recipes'] as $index => $recipe) {
            if (! is_array($recipe) || ! is_string($recipe['title'] ?? null) || trim($recipe['title']) === '') {
                throw new InvalidRecipeArchiveException('Recipe '.($index + 1).' in the export has no title.');
            }

            foreach (self::TEXT_FIELDS as $field) {
                if (isset($recipe[$field]) && ! is_scalar($recipe[$field])) {
                    throw new InvalidRecipeArchiveException('Recipe '.($index + 1)." has an invalid {$field}.");
                }
            }

            foreach (self::JSON_FIELDS as $field) {
                if (isset($recipe[$field]) && ! is_array($recipe[$field])) {
                    throw new InvalidRecipeArchiveException('Recipe '.($index + 1)." has an invalid {$field}.");
                }
            }
        }

        return $archive;
    }

    /**
     * Add the archive's recipes, skipping any already present (same source
     * URL, or same title for recipes without one) and repeats within the archive.
     *
     * @param  array{recipes: list<array<string, mixed>>}  $archive
     * @return array{imported: int, skipped: int}
     */
    public function import(array $archive, bool $dryRun = false): array
    {
        return DB::transaction(function () use ($archive, $dryRun) {
            $imported = 0;
            $skipped = 0;
            $knownKeys = $this->existingDuplicateKeys();

            foreach ($archive['recipes'] as $recipe) {
                $sourceUrl = isset($recipe['source_url']) ? (string) $recipe['source_url'] : null;
                $recipe['title'] = trim((string) $recipe['title']);
                $duplicateKey = $this->duplicateKey($sourceUrl, $recipe['title']);

                if ($sourceUrl === self::TEST_PRINT_SOURCE_URL || isset($knownKeys[$duplicateKey])) {
                    $skipped++;

                    continue;
                }

                $knownKeys[$duplicateKey] = true;
                $imported++;

                if (! $dryRun) {
                    $this->save($recipe);
                }
            }

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }

    /**
     * A recipe's identity for duplicate detection: its source URL, or its
     * trimmed title when it has none. Normalizing here, in PHP, keeps stored
     * and incoming titles compared by the same rule on every database.
     */
    private function duplicateKey(?string $sourceUrl, string $title): string
    {
        return $sourceUrl === null ? 'title:'.trim($title) : 'url:'.$sourceUrl;
    }

    /**
     * @return array<string, true>
     */
    private function existingDuplicateKeys(): array
    {
        $keys = [];

        foreach (Recipe::query()->select('source_url', 'title')->cursor() as $existing) {
            $keys[$this->duplicateKey($existing->source_url, $existing->title)] = true;
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $recipe
     */
    private function save(array $recipe): void
    {
        $attributes = [];

        foreach ([...self::TEXT_FIELDS, ...self::JSON_FIELDS] as $field) {
            $attributes[$field] = $recipe[$field] ?? null;
        }

        $attributes['created_at'] ??= now();
        $attributes['updated_at'] ??= $attributes['created_at'];

        (new Recipe)->forceFill($attributes)->save();
    }
}
