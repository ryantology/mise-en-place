<?php

namespace App\Console\Commands;

use App\Exceptions\InvalidRecipeArchiveException;
use App\Services\RecipeArchive;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('recipes:import {path : A JSON file made by recipes:export or the Export button} {--dry-run : Report counts without writing anything}')]
#[Description('Import recipes from a JSON export, skipping ones already present')]
class ImportRecipes extends Command
{
    public function handle(RecipeArchive $recipeArchive): int
    {
        $path = $this->argument('path');

        if (! is_file($path)) {
            $this->error('Export file not found: '.$path);

            return self::FAILURE;
        }

        try {
            $archive = $recipeArchive->decode((string) file_get_contents($path));
        } catch (InvalidRecipeArchiveException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $counts = $recipeArchive->import($archive, $dryRun);

        $this->info(($dryRun ? 'Would import ' : 'Imported ').$counts['imported'].' recipes, skipped '.$counts['skipped'].'.');

        return self::SUCCESS;
    }
}
