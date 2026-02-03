<?php
declare(strict_types=1);

return [
    /**
     * Application Name
     * Used for page titles and basic branding.
     */
    'name' => env('APP_NAME', 'Custom SaaS Framework'),

    /**
     * Environment Mode
     * This controls how the application behaves.
     *
     * Common values:
     * - local       (development on your machine)
     * - staging     (pre-production testing server)
     * - production  (live server)
     */
    'env' => env('APP_ENV', 'local'),

    /**
     * Debug Mode (VERY IMPORTANT)
     * When true, errors may display detailed information (file paths, stack traces).
     *
     * For security, debug MUST be false in production.
     *
     * Default behavior here:
     * - if APP_DEBUG is not set, we enable debug only in "local"
     */
    'debug' => (bool) env('APP_DEBUG', env('APP_ENV', 'local') === 'local'),

    /**
     * Application Key
     * Used for security features like session integrity and encryption.
     *
     * Format convention:
     * - base64:...  (Laravel-style)
     *
     * Generate with:
     *   php artisan key:generate
     */
    'key' => env('APP_KEY', null),

    /**
     * Application URL
     * Used for generating absolute URLs (future use: emails, redirects, etc.).
     */
    'url' => env('APP_URL', 'http://localhost:8000'),
];
