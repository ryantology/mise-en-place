<?php

namespace App\Http\Controllers;

use App\Models\PrintAgent;
use Inertia\Inertia;
use Inertia\Response;

class PrinterController extends Controller
{
    public function index(): Response
    {
        $printers = PrintAgent::with(['printJobs' => function ($query) {
            $query->with('recipe:id,title')
                ->latest('requested_at')
                ->limit(10);
        }])->get()->map(function (PrintAgent $agent) {
            return [
                'id' => $agent->id,
                'name' => $agent->name,
                'is_default' => $agent->is_default,
                'is_online' => $agent->last_seen_at && $agent->last_seen_at->greaterThan(now()->subMinutes(2)),
                'last_seen_at' => $agent->last_seen_at?->toISOString(),
                'recent_jobs' => $agent->printJobs->map(fn ($job) => [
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
}
