<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Http\Middleware;
use App\Exceptions\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Session\SessionManager;
use Closure;

/**
 * -------------------------------------------------------------------------
 * VerifyCsrfToken Middleware
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * CSRF is a security attack where a malicious website tries to make a user’s
 * browser submit a form to your website without permission.
 *
 * We protect users by requiring a secret token on all state-changing requests:
 * POST, PUT, PATCH, DELETE.
 *
 * If the token is missing or wrong, we reject the request (HTTP 419).
 */
final class VerifyCsrfToken implements Middleware
{
    /**
     * Methods that do not require CSRF.
     * @var string[]
     */
    private array $safeMethods = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, Closure $next): Response
    {
        $method = strtoupper($request->method());

        if (in_array($method, $this->safeMethods, true)) {
            return $next($request);
        }

        if ($this->inExceptList($request->path())) {
            return $next($request);
        }

        /** @var SessionManager $session */
        $session = app()->make('session');

        // Session must be started before verifying CSRF
        if (!$session->isStarted()) {
            $session->start($request);
        }

        $sessionToken = (string) $session->get('_token', '');
        $sentToken = $this->getTokenFromRequest($request);

        if ($sessionToken === '' || $sentToken === '' || !hash_equals($sessionToken, $sentToken)) {
            // Laravel uses 419 for CSRF mismatch.
            throw new HttpException(419, 'Page Expired (CSRF token mismatch)');
        }

        return $next($request);
    }

    private function getTokenFromRequest(Request $request): string
    {
        // Form field
        $token = $request->input('_token', '');
        if (is_string($token) && $token !== '') {
            return $token;
        }

        // Header commonly used by JS
        $h1 = $request->header('X-CSRF-TOKEN');
        if (is_string($h1) && $h1 !== '') {
            return $h1;
        }

        // Another common header used with XSRF cookie pattern
        $h2 = $request->header('X-XSRF-TOKEN');
        if (is_string($h2) && $h2 !== '') {
            return urldecode($h2);
        }

        return '';
    }

    private function inExceptList(string $path): bool
    {
        $except = (array) config('session.csrf_except', []);
        $path = $this->normalizePath($path);

        foreach ($except as $pattern) {
            $pattern = $this->normalizePath((string) $pattern);
            if ($pattern === '') {
                continue;
            }

            // Support wildcard "/*" patterns
            if (str_ends_with($pattern, '/*')) {
                $base = rtrim(substr($pattern, 0, -2), '/');
                if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
                    return true;
                }
                continue;
            }

            if ($path === $pattern) {
                return true;
            }
        }

        return false;
    }

    private function normalizePath(string $path): string
    {
        if ($path === '') {
            return '/';
        }

        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path;
    }
}
