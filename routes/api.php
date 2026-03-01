<?php

use App\Http\Controllers\PrintAgentApiController;
use App\Http\Middleware\AuthenticatePrintAgent;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::middleware(AuthenticatePrintAgent::class)
    ->prefix('agent')
    ->group(function () {
        Route::patch('/jobs/{printJob}', [PrintAgentApiController::class, 'updateJob']);

        // Broadcasting auth endpoint for WebSocket channel subscriptions.
        // Agents POST here to authenticate for private channels.
        Route::post('/broadcasting/auth', function () {
            return Broadcast::auth(request());
        });
    });
