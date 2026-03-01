<?php

use App\Models\PrintAgent;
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

Broadcast::channel('agent.{agentId}', function ($user, $agentId) {
    // $user is the PrintAgent, set via setUserResolver in AuthenticatePrintAgent middleware
    return $user instanceof PrintAgent && $user->id === (int) $agentId;
});
