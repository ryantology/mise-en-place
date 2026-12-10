<?php

namespace App\Console\Commands;

use App\Services\RecipeArchive;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('recipes:export {path : Where to write the JSON export} {--from= : Read recipes from this SQLite file instead of the app database}')]
#[Description('Export recipes to a JSON file that can be imported into another install')]
class ExportRecipes extends Command
{
    private const SOURCE_CONNECTION = 'recipe_export_source';

    public function handle(RecipeArchive $recipeArchive): int
    {
        $sourcePath = $this->option('from');
        $connection = null;

        if ($sourcePath !== null) {
            if (! is_file($sourcePath)) {
                $this->error('SQLite file not found: '.$sourcePath);

                return self::FAILURE;
            }

            config(['database.connections.'.self::SOURCE_CONNECTION => [
                'driver' => 'sqlite',
                'database' => $sourcePath,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ]]);
            $connection = self::SOURCE_CONNECTION;
        }

        try {
            $archive = $recipeArchive->export($connection);
        } finally {
            if ($connection !== null) {
                DB::purge($connection);
            }
        }

        $json = json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (@file_put_contents($this->argument('path'), $json) === false) {
            $this->error('Could not write '.$this->argument('path'));

            return self::FAILURE;
        }

        $this->info('Exported '.count($archive['recipes']).' recipes to '.$this->argument('path').'.');

        return self::SUCCESS;
    }
}
