<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Http\Middleware;
use App\Http\Request;
use App\Http\Response;
use App\Session\SessionManager;
use Closure;

/**
 * -------------------------------------------------------------------------
 * StartSession Middleware
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * A "session" is how a website remembers a user between page loads.
 * Examples:
 * - staying logged in
 * - remembering a shopping cart
 * - storing a CSRF token (security)
 *
 * This middleware:
 * 1) starts the session early
 * 2) ensures a CSRF token exists
 * 3) (optional) provides a readable XSRF-TOKEN cookie for JavaScript clients
 */
final class StartSession implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var SessionManager $session */
        $session = app()->make('session');

        $session->start($request);

        // Ensure CSRF token exists
        if (!$session->has('_token')) {
            $session->put('_token', bin2hex(random_bytes(32)));
        }

        $response = $next($request);

        // Optional: Provide XSRF-TOKEN cookie for JS clients (not HttpOnly by design)
        $xsrfEnabled = (bool) config('session.xsrf_cookie', true);
        if ($xsrfEnabled) {
            $response = $this->attachXsrfCookie($request, $response, (string) $session->get('_token'));
        }

        // Clear flash at end of request
        $session->clearFlash();

        return $response;
    }

    private function attachXsrfCookie(Request $request, Response $response, string $token): Response
    {
        $path = (string) config('session.path', '/');

        $domain = config('session.domain', null);
        $domain = is_string($domain) && $domain !== '' ? $domain : '';

        $sameSite = (string) config('session.same_site', 'Lax');
        $sameSite = in_array($sameSite, ['Lax', 'Strict', 'None'], true) ? $sameSite : 'Lax';

        $secure = config('session.secure', null);
        $secureFlag = is_bool($secure) ? $secure : $this->isHttps($request);

        $minutes = (int) config('session.lifetime', 120);
        $maxAge = max(60, $minutes * 60);

        return $response->setCookie('XSRF-TOKEN', $token, [
            'path' => $path,
            'domain' => $domain,
            'secure' => $secureFlag,
            'httponly' => false, // intentionally readable by JS
            'samesite' => $sameSite,
            'max_age' => $maxAge,
        ]);
    }

    private function isHttps(Request $request): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';
        if ($https !== '' && strtolower((string) $https) !== 'off') {
            return true;
        }

        $forwardedProto = $request->header('X-Forwarded-Proto');
        if (is_string($forwardedProto) && strtolower($forwardedProto) === 'https') {
            return true;
        }

        return false;
    }
}
