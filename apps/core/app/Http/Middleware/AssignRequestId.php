<?php

namespace App\Http\Middleware;

use App\Support\Http\RequestContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assigns a sanitized X-Request-Id to every API request and records HTTP metadata
 * in RequestContext for structured logs and audit entries.
 */
final class AssignRequestId
{
    public function __construct(private readonly RequestContext $requestContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->header('X-Request-Id');
        $requestId = is_string($incoming) && preg_match('/^[A-Za-z0-9._-]{1,100}$/', $incoming) === 1
            ? $incoming
            : (string) Str::uuid();

        $userAgent = $request->userAgent();
        $truncatedUa = $userAgent !== null ? substr($userAgent, 0, 512) : null;

        $this->requestContext->set($requestId, $request->ip(), $truncatedUa);
        Log::withContext(['request_id' => $requestId]);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
