<?php

namespace App\Http\Controllers;

use App\Enums\PrintJobSection;
use App\Enums\PrintJobStatus;
use App\Models\Printer;
use App\Models\Recipe;
use App\Services\ReceiptFormatterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                'ip_address' => $printer->ip_address,
                'port' => $printer->port,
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
            'ip_address' => 'required|ip',
            'port' => 'nullable|integer|min:1|max:65535',
            'paper_width' => 'nullable|integer|in:58,80',
            'condensed' => 'nullable|boolean',
        ]);

        $isDefault = Printer::count() === 0;

        Printer::create([
            'name' => $validated['name'],
            'ip_address' => $validated['ip_address'],
            'port' => $validated['port'] ?? 9100,
            'paper_width' => $validated['paper_width'] ?? 80,
            'condensed' => $validated['condensed'] ?? false,
            'is_default' => $isDefault,
        ]);

        return redirect()->route('printers.index')
            ->with('success', 'Printer added.');
    }

    public function update(Request $request, Printer $printer): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'ip_address' => 'required|ip',
            'port' => 'nullable|integer|min:1|max:65535',
            'paper_width' => 'nullable|integer|in:58,80',
            'condensed' => 'nullable|boolean',
        ]);

        $printer->update([
            'name' => $validated['name'],
            'ip_address' => $validated['ip_address'],
            'port' => $validated['port'] ?? 9100,
            'paper_width' => $validated['paper_width'] ?? 80,
            'condensed' => $validated['condensed'] ?? false,
        ]);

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

    public function testPrint(Printer $printer, ReceiptFormatterService $formatter): RedirectResponse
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
            $formatter->printToNetwork($recipe, $printer->ip_address, $printer->port, $lineWidth);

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
