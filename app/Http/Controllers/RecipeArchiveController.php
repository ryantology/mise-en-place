<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidRecipeArchiveException;
use App\Services\RecipeArchive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecipeArchiveController extends Controller
{
    public function export(RecipeArchive $recipeArchive): StreamedResponse
    {
        $json = json_encode(
            $recipeArchive->export(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return response()->streamDownload(
            function () use ($json) {
                echo $json;
            },
            'mise-en-place-recipes-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json'],
        );
    }

    public function import(Request $request, RecipeArchive $recipeArchive): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        try {
            $archive = $recipeArchive->decode((string) $request->file('file')->get());
        } catch (InvalidRecipeArchiveException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $counts = $recipeArchive->import($archive);

        return redirect()->route('recipes.index')->with(
            'success',
            "Imported {$counts['imported']} recipes. Skipped {$counts['skipped']} already here.",
        );
    }
}
