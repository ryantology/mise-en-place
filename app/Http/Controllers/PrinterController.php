<?php

namespace App\Http\Controllers;

use App\Events\PrintJobCreated;
use App\Models\PrintAgent;
use App\Models\Recipe;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrinterController extends Controller
{
    public function index(): Response
    {
        $printers = PrintAgent::with(['printJobs' => function ($query) {
            $query->with('recipe:id,title')
                ->latest('requested_at');
        }])->get()->map(function (PrintAgent $agent) {
            return [
                'id' => $agent->id,
                'name' => $agent->name,
                'is_default' => $agent->is_default,
                'is_online' => $agent->last_seen_at && $agent->last_seen_at->greaterThan(now()->subMinutes(2)),
                'last_seen_at' => $agent->last_seen_at?->toISOString(),
                'recent_jobs' => $agent->printJobs->take(10)->map(fn ($job) => [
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
        ]);

        $isDefault = PrintAgent::count() === 0;

        $agent = PrintAgent::create([
            'name' => $validated['name'],
            'is_default' => $isDefault,
        ]);

        return redirect()->route('printers.index')
            ->with('created_printer', [
                'id' => $agent->id,
                'name' => $agent->name,
                'api_token' => $agent->api_token,
            ]);
    }

    public function destroy(PrintAgent $printAgent): RedirectResponse
    {
        $printAgent->delete();

        return redirect()->route('printers.index')
            ->with('success', 'Printer deleted.');
    }

    public function setDefault(PrintAgent $printAgent): RedirectResponse
    {
        PrintAgent::where('is_default', true)->update(['is_default' => false]);
        $printAgent->update(['is_default' => true]);

        return redirect()->route('printers.index')
            ->with('success', "{$printAgent->name} is now the default printer.");
    }

    public function testPrint(PrintAgent $printAgent): RedirectResponse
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
            'print_agent_id' => $printAgent->id,
            'status' => 'pending',
            'section' => 'all',
            'requested_at' => now(),
        ]);

        PrintJobCreated::dispatch($printJob);

        return redirect()->route('printers.index')
            ->with('success', 'Test print job queued.');
    }
}
