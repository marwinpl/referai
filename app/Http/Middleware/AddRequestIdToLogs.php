<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attaches a request id to every log line written during this request, so
 * `railway logs` can be filtered down to one request (Faza 6: log
 * correlation, no separate log aggregator in the MVP). Reuses Railway's own
 * edge-assigned id when present instead of minting a second one.
 */
class AddRequestIdToLogs
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->header('X-Railway-Request-Id') ?: (string) Str::uuid();

        Log::shareContext(['request_id' => $requestId]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
