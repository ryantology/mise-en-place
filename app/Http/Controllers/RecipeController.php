<?php

namespace App\Http\Controllers;

use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Enums\PrintJobSection;
use App\Enums\PrintJobStatus;
use App\Exceptions\PrintShimException;
use App\Exceptions\RecipeRefusedException;
use App\Models\Printer;
use App\Models\Recipe;
use App\Services\PrintShimClient;
use App\Services\ReceiptFormatterService;
use App\Services\RecipeParserService;
use App\Services\RecipeScraperService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class RecipeController extends Controller
{
    private const REFUSAL_MESSAGE = 'Claude declined to process this recipe, so retrying will not help. Try a different recipe source.';

    public function index(): Response
    {
        return Inertia::render('Recipes/Index', [
            'recipes' => Recipe::select('id', 'title', 'source_url', 'created_at')
                ->latest()
                ->get(),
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

        try {
            $scraped = $scraper->scrape($validated['url']);
        } catch (\Exception $e) {
            Log::error('Recipe scraping failed', ['url' => $validated['url'], 'error' => $e->getMessage()]);

            $message = str_contains($e->getMessage(), '403')
                ? 'The site blocked the request (bot protection). Try again in a moment — it may be temporary.'
                : 'Could not scrape the recipe page. Please check the URL and try again.';

            return back()->with('error', $message);
        }

        if (empty($scraped['raw_text'])) {
            return back()->with('error', 'Could not extract recipe content from that page. Try a different URL.');
        }

        try {
            $parsed = $parser->parse($scraped['raw_text']);
        } catch (RecipeRefusedException $e) {
            Log::warning('Recipe parsing refused', ['url' => $validated['url']]);

            return back()->with('error', self::REFUSAL_MESSAGE);
        } catch (\Exception $e) {
            Log::error('Recipe parsing failed', ['url' => $validated['url'], 'error' => $e->getMessage()]);

            return back()->with('error', self::parseApiError($e));
        }

        $recipe = Recipe::create([
            'title' => $parsed['title'],
            'source_url' => $validated['url'],
            'servings' => $parsed['servings'],
            'prep_time' => $parsed['prep_time'],
            'cook_time' => $parsed['cook_time'],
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
        $printer = Printer::where('is_default', true)->first() ?? Printer::first();
        $lineWidth = $printer
            ? ReceiptFormatterService::lineWidth($printer->paper_width, $printer->condensed)
            : 42;

        return Inertia::render('Recipes/Show', [
            'recipe' => $recipe->only([
                'id',
                'title',
                'source_url',
                'servings',
                'prep_time',
                'cook_time',
                'shopping_list',
                'mise_en_place',
                'cooking_steps',
                'created_at',
            ]),
            'lineWidth' => $lineWidth,
        ]);
    }

    public function destroy(Recipe $recipe)
    {
        $recipe->delete();

        return redirect()->route('recipes.index')->with('success', 'Recipe deleted.');
    }

    public function reparse(Recipe $recipe, RecipeParserService $parser)
    {
        if (empty($recipe->raw_text)) {
            return back()->with('error', 'No raw text available to re-parse.');
        }

        try {
            $parsed = $parser->parse($recipe->raw_text);
        } catch (RecipeRefusedException $e) {
            Log::warning('Recipe re-parse refused', ['recipe_id' => $recipe->id]);

            return back()->with('error', self::REFUSAL_MESSAGE);
        } catch (\Exception $e) {
            Log::error('Recipe re-parse failed', ['recipe_id' => $recipe->id, 'error' => $e->getMessage()]);

            return back()->with('error', self::parseApiError($e));
        }

        $recipe->update([
            'title' => $parsed['title'],
            'servings' => $parsed['servings'],
            'prep_time' => $parsed['prep_time'],
            'cook_time' => $parsed['cook_time'],
            'parsed_data' => $parsed,
            'shopping_list' => $parsed['shopping_list'],
            'mise_en_place' => $parsed['mise_en_place'],
            'cooking_steps' => $parsed['cooking_steps'],
        ]);

        return back()->with('success', 'Recipe re-parsed successfully.');
    }

    public function print(Recipe $recipe, ReceiptFormatterService $formatter, PrintShimClient $printShim)
    {
        $printer = Printer::where('is_default', true)->first()
            ?? Printer::first();

        if (! $printer) {
            return back()->with('error', 'No printer configured. Add one in Printer settings.');
        }

        $printJob = $recipe->printJobs()->create([
            'printer_id' => $printer->id,
            'status' => PrintJobStatus::Failed,
            'section' => PrintJobSection::All,
            'requested_at' => now(),
        ]);

        try {
            $lineWidth = ReceiptFormatterService::lineWidth($printer->paper_width, $printer->condensed);
            $printShim->print($printer, $formatter->render($recipe, $lineWidth));

            $printJob->update([
                'status' => PrintJobStatus::Completed,
                'completed_at' => now(),
            ]);

            return back()->with('success', 'Printed successfully.');
        } catch (PrintShimException $exception) {
            $errorMessage = $exception->getMessage();
            $flashMessage = "Print failed: {$errorMessage}";
        } catch (\Throwable $exception) {
            Log::error('Recipe print failed', [
                'recipe_id' => $recipe->id,
                'printer_id' => $printer->id,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $errorMessage = $flashMessage = PrinterController::GENERIC_PRINT_FAILURE;
        }

        $printJob->update([
            'error_message' => $errorMessage,
            'completed_at' => now(),
        ]);

        return back()->with('error', $flashMessage);
    }

    /**
     * Map a parsing failure to a message the user can act on.
     */
    private static function parseApiError(\Exception $exception): string
    {
        return match (true) {
            // Low credit balance has no dedicated status code; the API returns it as a 400.
            $exception instanceof BadRequestException
                && str_contains(strtolower($exception->getMessage()), 'credit balance is too low') => 'Your Anthropic API credit balance is too low. Please add credits at console.anthropic.com to continue parsing recipes.',
            $exception instanceof AuthenticationException => 'The Anthropic API key is invalid. Please check your ANTHROPIC_API_KEY configuration.',
            $exception instanceof RateLimitException => 'The Anthropic API rate limit has been reached. Please wait a moment and try again.',
            default => 'Failed to parse the recipe. Please try again.',
        };
    }
}
