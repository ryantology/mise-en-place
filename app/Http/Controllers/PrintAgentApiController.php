<?php

namespace App\Http\Controllers;

use App\Models\PrintJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrintAgentApiController extends Controller
{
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

        $updateData = [
            'status' => $validated['status'],
            'error_message' => $validated['error_message'] ?? null,
        ];

        if ($validated['status'] === 'completed' || $validated['status'] === 'failed') {
            $updateData['completed_at'] = now();
        }

        $printJob->update($updateData);

        return response()->json(['status' => 'ok']);
    }
}
