<?php

namespace App\Http\Controllers;

use App\Models\PrintJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrintAgentApiController extends Controller
{
    private const ALLOWED_TRANSITIONS = [
        'pending' => ['sent'],
        'sent' => ['completed', 'failed'],
    ];

    public function updateJob(Request $request, PrintJob $printJob): JsonResponse
    {
        $agent = $request->attributes->get('print_agent');

        if ($printJob->print_agent_id !== $agent->id) {
            return response()->json(['error' => 'Not your job'], 403);
        }

        $validated = $request->validate([
            'status' => 'required|in:sent,completed,failed',
            'error_message' => 'nullable|string|max:1000',
        ]);

        $allowed = self::ALLOWED_TRANSITIONS[$printJob->status] ?? [];

        if (! in_array($validated['status'], $allowed)) {
            return response()->json([
                'error' => "Cannot transition from {$printJob->status} to {$validated['status']}",
            ], 409);
        }

        $updateData = [
            'status' => $validated['status'],
            'error_message' => $validated['error_message'] ?? null,
        ];

        if ($validated['status'] === 'completed' || $validated['status'] === 'failed') {
            $updateData['completed_at'] = now();
        }

        $printJob->update($updateData);

        if (in_array($validated['status'], ['completed', 'failed'])) {
            $recipe = $printJob->recipe;
            if ($recipe && $recipe->source_url === 'mise-en-place://test-print') {
                $recipe->delete();
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
