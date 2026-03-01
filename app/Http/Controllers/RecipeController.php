<?php

namespace App\Http\Controllers;

use App\Models\Recipe;
use App\Services\RecipeParserService;
use App\Services\RecipeScraperService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecipeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Recipes/Index', [
            'recipes' => Recipe::latest()->get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Recipes/Create');
    }

    public function store(Request $request, RecipeScraperService $scraper, RecipeParserService $parser)
    {
        $validated = $request->validate([
            'url' => 'required|url',
        ]);

        // Scrape the recipe page
        $scraped = $scraper->scrape($validated['url']);

        // Parse with Claude
        $parsed = $parser->parse($scraped['raw_text']);

        // Save the recipe
        $recipe = Recipe::create([
            'title' => $parsed['title'],
            'source_url' => $validated['url'],
            'original_html' => $scraped['original_html'],
            'raw_text' => $scraped['raw_text'],
            'parsed_data' => $parsed,
            'shopping_list' => $parsed['shopping_list'],
            'mise_en_place' => $parsed['mise_en_place'],
            'cooking_steps' => $parsed['cooking_steps'],
        ]);

        return redirect()->route('recipes.show', $recipe);
    }

    public function show(Recipe $recipe): Response
    {
        return Inertia::render('Recipes/Show', [
            'recipe' => $recipe,
        ]);
    }
}
