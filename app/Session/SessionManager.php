<?php
declare(strict_types=1);

namespace App\Session;

use App\Http\Request;

/**
 * -------------------------------------------------------------------------
 * SessionManager
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * Sessions are how the server "remembers" a visitor across multiple pages.
 *
 * Example:
 * - You log in on page 1
 * - You visit /dashboard on page 2
 * - The session cookie tells the server you're the same person
 *
 * This class:
 * - starts the PHP session safely
 * - provides helper methods like get(), put(), flash(), regenerate()
 */
final class SessionManager
{
    private bool $started = false;

    public function start(Request $request): void
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;
            return;
        }

        // If headers already sent, PHP cannot set session cookies safely.
        // We fail silently to avoid fatal warnings, but the app will behave "stateless".
        if (headers_sent()) {
            return;
        }

        $cookieName = (string) config('session.cookie', 'app_session');
        $lifetimeMinutes = (int) config('session.lifetime', 120);

        $path = (string) config('session.path', '/');
        $domain = config('session.domain', null);
        $domain = is_string($domain) && $domain !== '' ? $domain : '';

        $sameSite = (string) config('session.same_site', 'Lax');
        $sameSite = $this->normalizeSameSite($sameSite);

        $httpOnly = (bool) config('session.http_only', true);
        $strict = (bool) config('session.strict', true);

        $secure = config('session.secure', null);
        if (is_bool($secure)) {
            $secureFlag = $secure;
        } else {
            $secureFlag = $this->isHttps($request);
        }

        // Browser requirement: SameSite=None must be Secure
        if ($sameSite === 'None') {
            $secureFlag = true;
        }

        // Core secure session settings
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', $httpOnly ? '1' : '0');
        ini_set('session.cookie_secure', $secureFlag ? '1' : '0');
        ini_set('session.cookie_samesite', $sameSite);

        if ($strict) {
            ini_set('session.use_strict_mode', '1');
        }

        session_name($cookieName);

        // Must be set before session_start()
        session_set_cookie_params([
            'lifetime' => max(0, $lifetimeMinutes) * 60,
            'path' => $path,
            'domain' => $domain !== '' ? $domain : null,
            'secure' => $secureFlag,
            'httponly' => $httpOnly,
            'samesite' => $sameSite,
        ]);

        session_start();

        $this->started = true;

        // Ensure flash arrays exist
        if (!isset($_SESSION['_flash_old']) || !is_array($_SESSION['_flash_old'])) {
            $_SESSION['_flash_old'] = [];
        }
        if (!isset($_SESSION['_flash_new']) || !is_array($_SESSION['_flash_new'])) {
            $_SESSION['_flash_new'] = [];
        }
    }

    public function isStarted(): bool
    {
        return $this->started || session_status() === PHP_SESSION_ACTIVE;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $_SESSION);
    }

    public function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);
        return $value;
    }

    /**
     * Regenerate session ID to mitigate session fixation.
     * Call after login or privilege changes.
     */
    public function regenerate(bool $deleteOldSession = true): void
    {
        if (!$this->isStarted()) {
            return;
        }
        session_regenerate_id($deleteOldSession);
    }

    /**
     * Flash data (Laravel-like).
     *
     * Behavior:
     * - flash('msg', 'Saved!') sets the value for the NEXT request
     * - getFlash('msg') reads it when the next request happens
     *
     * This makes flash ideal for "redirect back with success message".
     */
    public function flash(string $key, mixed $value): void
    {
        if (!isset($_SESSION['_flash_new']) || !is_array($_SESSION['_flash_new'])) {
            $_SESSION['_flash_new'] = [];
        }

        $_SESSION['_flash_new'][$key] = $value;
    }

    /**
     * Get a flashed value.
     *
     * We check both:
     * - _flash_old (the standard "available now")
     * - _flash_new (rare case: if user flashes and reads in same request)
     */
    public function getFlash(string $key, mixed $default = null): mixed
    {
        if (isset($_SESSION['_flash_old']) && is_array($_SESSION['_flash_old']) && array_key_exists($key, $_SESSION['_flash_old'])) {
            return $_SESSION['_flash_old'][$key];
        }

        if (isset($_SESSION['_flash_new']) && is_array($_SESSION['_flash_new']) && array_key_exists($key, $_SESSION['_flash_new'])) {
            return $_SESSION['_flash_new'][$key];
        }

        return $default;
    }

    /**
     * End-of-request housekeeping for flash data.
     *
     * Your StartSession middleware calls clearFlash() after the response is created.
     * We keep the method name for compatibility, but implement "flash aging":
     *
     * - Remove old flash (it has now been displayed)
     * - Promote new flash to old, so it becomes available next request
     */
    public function clearFlash(): void
    {
        // remove old
        unset($_SESSION['_flash_old']);

        // promote new -> old
        $new = $_SESSION['_flash_new'] ?? [];
        $_SESSION['_flash_old'] = is_array($new) ? $new : [];

        // reset new
        $_SESSION['_flash_new'] = [];
    }

    private function normalizeSameSite(string $value): string
    {
        $v = strtolower(trim($value));
        return match ($v) {
            'strict' => 'Strict',
            'none' => 'None',
            default => 'Lax',
        };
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
