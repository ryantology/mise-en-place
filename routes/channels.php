<?php

use App\Models\PrintAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Agent Channel Authorization
|--------------------------------------------------------------------------
|
| Print agents authenticate via Bearer token (handled by AuthenticatePrintAgent
| middleware). The agent.{agentId} channel verifies the authenticated agent
| matches the channel's agent ID.
|
*/

Broadcast::channel('agent.{agentId}', function ($user, $agentId, Request $request) {
    // The print agent is attached to the request by AuthenticatePrintAgent middleware
    $agent = $request->attributes->get('print_agent');

    if ($agent && $agent->id === (int) $agentId) {
        return true;
    }

    return false;
});
