<?php

namespace App\Http\Controllers;

use App\Models\PrintAgent;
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
}
