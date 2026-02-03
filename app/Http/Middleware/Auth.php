<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Http\Middleware;
use App\Http\Request;
use App\Http\Response;
use Closure;

/**
 * -------------------------------------------------------------------------
 * Auth Middleware (Placeholder)
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * Some pages should only be accessible when the user is logged in.
 *
 * This middleware is a placeholder until we build real authentication.
 *
 * Current behavior (temporary for testing):
 * - If the URL contains ?auth=0, we treat the user as "not logged in".
 * - Otherwise, allow the request.
 */
final class Auth implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((string) $request->query('auth', '1') === '0') {
            // Basic content negotiation
            $accept = strtolower((string) ($request->header('Accept') ?? ''));
            if (str_contains($accept, 'application/json')) {
                return Response::json(['message' => 'Unauthenticated'], 401);
            }

            return Response::html('401 Unauthorized', 401);
        }

        return $next($request);
    }
}
