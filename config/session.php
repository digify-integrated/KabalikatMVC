<?php
declare(strict_types=1);

return [
    /**
     * Session Cookie Name
     * This is the cookie stored in the browser.
     */
    'cookie' => env('SESSION_COOKIE', 'kabalikat_session'),

    /**
     * Session Lifetime (in minutes)
     * After this time of inactivity, the session should expire.
     */
    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    /**
     * Cookie scope settings
     * - path: usually "/"
     * - domain: usually null (auto) unless you need subdomains
     */
    'path' => env('SESSION_PATH', '/'),
    'domain' => env('SESSION_DOMAIN', null),

    /**
     * Secure Cookies (HTTPS)
     * - true  => only send cookie over HTTPS
     * - false => allow HTTP (not recommended in production)
     * - null  => auto-detect based on request HTTPS (useful in local dev)
     *
     * Production recommendation:
     *   SESSION_SECURE=true
     */
    'secure' => env('SESSION_SECURE', null),

    /**
     * HttpOnly Cookies
     * If true, JavaScript cannot read the session cookie.
     * This reduces damage from XSS.
     */
    'http_only' => true,

    /**
     * SameSite policy
     * - Lax   (good default, helps protect against CSRF)
     * - Strict (strongest protection, but may break some external auth flows)
     * - None  (only when cross-site cookies are needed; MUST be Secure)
     */
    'same_site' => env('SESSION_SAMESITE', 'Lax'),

    /**
     * Strict Mode
     * Helps prevent session fixation attacks.
     */
    'strict' => true,

    /**
     * XSRF Cookie
     * If true, we also set a non-HttpOnly cookie (XSRF-TOKEN) for JavaScript frameworks.
     * This is optional.
     */
    'xsrf_cookie' => (bool) env('XSRF_COOKIE', true),

    /**
     * CSRF Exclusions
     * Routes that should skip CSRF verification.
     * Use sparingly (only for trusted webhooks, etc.).
     *
     * Example:
     *   '/webhook/*'
     */
    'csrf_except' => [
        // '/webhook/*',
    ],
];
