<?php

namespace App\Http\Controllers;

use App\Services\RelaySetupService;
use Illuminate\Http\JsonResponse;

class RelaySetupController extends Controller
{
    /**
     * Exchange a single-use setup code for the printer's relay token.
     */
    public function __invoke(string $code, RelaySetupService $relaySetupService): JsonResponse
    {
        $token = $relaySetupService->redeem($code);

        if ($token === null) {
            return response()->json(['error' => 'Setup link is invalid, expired, or already used.'], 404)
                ->header('Cache-Control', 'no-store');
        }

        return response()->json(['token' => $token])
            ->header('Cache-Control', 'no-store, private');
    }
}
