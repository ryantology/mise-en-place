<?php

namespace App\Http\Middleware;

use App\Models\PrintAgent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePrintAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return response()->json(['error' => 'Missing API token'], 401);
        }

        $agent = PrintAgent::where('api_token', $token)->first();

        if (! $agent) {
            return response()->json(['error' => 'Invalid API token'], 401);
        }

        $request->attributes->set('print_agent', $agent);
        $request->setUserResolver(fn () => $agent);

        return $next($request);
    }
}
