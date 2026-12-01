<?php

namespace App\Http\Controllers;

use App\Enums\PrintJobSection;
use App\Enums\PrintJobStatus;
use App\Models\Printer;
use App\Models\Recipe;
use App\Services\PrintShimClient;
use App\Services\ReceiptFormatterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PrinterController extends Controller
{
    public function index(): Response
    {
        $printers = Printer::with(['printJobs' => function ($query) {
            $query->with('recipe:id,title')
                ->latest('requested_at');
        }])->get()->map(function (Printer $printer) {
            return [
                'id' => $printer->id,
                'name' => $printer->name,
                'endpoint_url' => $printer->endpoint_url,
                'cf_access_client_id' => $printer->cf_access_client_id,
                'has_shim_token' => filled($printer->shim_token),
                'has_cf_access_client_secret' => filled($printer->cf_access_client_secret),
                'paper_width' => $printer->paper_width,
                'condensed' => $printer->condensed,
                'is_default' => $printer->is_default,
                'recent_jobs' => $printer->printJobs->take(10)->map(fn ($job) => [
                    'id' => $job->id,
                    'recipe_title' => $job->recipe?->title ?? 'Unknown',
                    'status' => $job->status,
                    'section' => $job->section,
                    'requested_at' => $job->requested_at?->toISOString(),
                    'completed_at' => $job->completed_at?->toISOString(),
                    'error_message' => $job->error_message,
                ]),
            ];
        });

        return Inertia::render('Printers/Index', [
            'printers' => $printers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'endpoint_url' => 'required|url:https|max:255',
            'shim_token' => 'required|string',
            'cf_access_client_id' => 'nullable|string|max:255',
            'cf_access_client_secret' => 'nullable|string|required_with:cf_access_client_id',
            'paper_width' => 'nullable|integer|in:58,80',
            'condensed' => 'nullable|boolean',
        ]);

        Printer::create([
            'name' => $validated['name'],
            'endpoint_url' => rtrim($validated['endpoint_url'], '/'),
            'shim_token' => $validated['shim_token'],
            'cf_access_client_id' => $validated['cf_access_client_id'] ?? null,
            'cf_access_client_secret' => $validated['cf_access_client_secret'] ?? null,
            'paper_width' => $validated['paper_width'] ?? 80,
            'condensed' => $validated['condensed'] ?? false,
            'is_default' => Printer::count() === 0,
        ]);

        return redirect()->route('printers.index')
            ->with('success', 'Printer added.');
    }

    public function update(Request $request, Printer $printer): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'endpoint_url' => 'required|url:https|max:255',
            'shim_token' => 'nullable|string',
            'cf_access_client_id' => 'nullable|string|max:255',
            'cf_access_client_secret' => 'nullable|string',
            'paper_width' => 'nullable|integer|in:58,80',
            'condensed' => 'nullable|boolean',
        ]);

        $attributes = [
            'name' => $validated['name'],
            'endpoint_url' => rtrim($validated['endpoint_url'], '/'),
            'cf_access_client_id' => $validated['cf_access_client_id'] ?? null,
            'paper_width' => $validated['paper_width'] ?? 80,
            'condensed' => $validated['condensed'] ?? false,
        ];

        // Blank secrets mean "keep the stored value"; stored values are never sent to the browser.
        if (filled($validated['shim_token'] ?? null)) {
            $attributes['shim_token'] = $validated['shim_token'];
        }

        if (blank($attributes['cf_access_client_id'])) {
            $attributes['cf_access_client_secret'] = null;
        } elseif (filled($validated['cf_access_client_secret'] ?? null)) {
            $attributes['cf_access_client_secret'] = $validated['cf_access_client_secret'];
        } elseif (blank($printer->cf_access_client_secret)) {
            throw ValidationException::withMessages([
                'cf_access_client_secret' => 'The access client secret is required when a client ID is set.',
            ]);
        }

        $printer->update($attributes);

        return redirect()->route('printers.index')
            ->with('success', 'Printer updated.');
    }

    public function destroy(Printer $printer): RedirectResponse
    {
        $printer->delete();

        return redirect()->route('printers.index')
            ->with('success', 'Printer deleted.');
    }

    public function setDefault(Printer $printer): RedirectResponse
    {
        Printer::where('is_default', true)->update(['is_default' => false]);
        $printer->update(['is_default' => true]);

        return redirect()->route('printers.index')
            ->with('success', "{$printer->name} is now the default printer.");
    }

    public function status(Printer $printer, PrintShimClient $printShim): JsonResponse
    {
        return response()->json($printShim->status($printer));
    }

    public function testPrint(Printer $printer, ReceiptFormatterService $formatter, PrintShimClient $printShim): RedirectResponse
    {
        $recipe = Recipe::create([
            'title' => 'Test Print',
            'source_url' => 'mise-en-place://test-print',
            'shopping_list' => [
                'produce' => [
                    ['item' => 'Lemons', 'quantity' => '2'],
                    ['item' => 'Fresh basil', 'quantity' => '1 bunch'],
                ],
                'pantry' => [
                    ['item' => 'Olive oil', 'quantity' => '2 tbsp'],
                    ['item' => 'Salt', 'quantity' => 'to taste'],
                ],
            ],
            'mise_en_place' => [
                [
                    'step' => 1,
                    'label' => 'Prep ingredients',
                    'dry' => [
                        ['ingredient' => 'Salt', 'quantity' => '1 tsp', 'prep' => ''],
                    ],
                    'wet' => [
                        ['ingredient' => 'Olive oil', 'quantity' => '2 tbsp', 'prep' => ''],
                        ['ingredient' => 'Lemon juice', 'quantity' => '1 tbsp', 'prep' => 'freshly squeezed'],
                    ],
                ],
            ],
            'cooking_steps' => [
                ['step' => 1, 'instruction' => 'This is a test print. If you can read this, your printer is working correctly.'],
            ],
        ]);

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

            $recipe->delete();

            return redirect()->route('printers.index')
                ->with('success', 'Test print sent successfully.');
        } catch (\Exception $e) {
            $printJob->update([
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            $recipe->delete();

            return redirect()->route('printers.index')
                ->with('error', "Print failed: {$e->getMessage()}");
        }
    }
}
