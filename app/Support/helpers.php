<?php
declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * Global Helper Functions
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * These are small "shortcut functions" used across the framework.
 * They exist to make code easier to read and write.
 *
 * Examples:
 * - config('app.env') reads a configuration value
 * - view('home', ['name' => 'Lawrence']) renders a page (HTML)
 * - route('users.show', ['id' => 42]) generates a URL
 * - db()->select('SELECT ... WHERE id = ?', [$id]) runs a safe query
 *
 * Security reminders:
 * - Use {{ ... }} in templates for escaping (prevents XSS).
 * - Use @csrf in HTML forms (prevents CSRF attacks).
 * - Avoid printing user input with {!! ... !!} unless it is trusted HTML.
 */

use App\Config\Repository;
use App\Database\Connection;
use App\Database\DatabaseManager;
use App\Foundation\Application;
use App\Http\Response;
use App\Routing\Router;
use App\Session\SessionManager;
use App\View\ViewFactory;
use App\View\View;
use RuntimeException;

/**
 * Get the application container.
 *
 * The container stores shared services like config, router, db, view, etc.
 */
function app(): Application
{
    /** @var mixed $app */
    $app = $GLOBALS['app'] ?? null;

    if (!$app instanceof Application) {
        throw new RuntimeException('Application container is not bootstrapped. Did you require bootstrap/app.php?');
    }

    return $app;
}

/**
 * Read a value from environment variables.
 *
 * It converts common string values:
 *   "true"  -> true
 *   "false" -> false
 *   "null"  -> null
 *   "empty" -> ""
 *
 * Everything else returns as a string.
 */
function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);

    if ($value === false || $value === null) {
        return $default;
    }

    $value = trim((string) $value);
    $lower = strtolower($value);

    return match ($lower) {
        'true', '(true)' => true,
        'false', '(false)' => false,
        'null', '(null)' => null,
        'empty', '(empty)' => '',
        default => $value,
    };
}

/**
 * Get a value from the config repository using "dot notation".
 *
 * Example:
 *   config('app.env') -> 'local'
 *   config('database.connections.mysql.host') -> '127.0.0.1'
 */
function config(string $key, mixed $default = null): mixed
{
    /** @var Repository $repo */
    $repo = app()->make('config');

    return $repo->get($key, $default);
}

/**
 * Escape output for safe HTML display (prevents XSS).
 *
 * Example:
 *   echo e($name);
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * -------------------------------------------------------------------------
 * Response helpers
 * -------------------------------------------------------------------------
 */

/**
 * Create a basic HTTP response.
 *
 * Example:
 *   return response('Hello', 200);
 */
function response(string $body = '', int $status = 200, array $headers = []): Response
{
    return new Response($body, $status, $headers);
}

/**
 * Return a JSON response.
 */
function json(array $data, int $status = 200): Response
{
    return Response::json($data, $status);
}

/**
 * Redirect to another URL.
 */
function redirect(string $to, int $status = 302): Response
{
    return Response::redirect($to, $status);
}

/**
 * Render a view and return an HTTP Response directly.
 *
 * This is convenient inside controllers:
 *   return view_response('home', ['name' => 'Lawrence']);
 */
function view_response(string $name, array $data = [], int $status = 200, array $headers = []): Response
{
    $html = view($name, $data);
    $resp = Response::html($html, $status);

    foreach ($headers as $k => $v) {
        $resp->header((string) $k, (string) $v);
    }

    return $resp;
}

/**
 * Generate a URL from a named route.
 *
 * Example:
 *   route('users.show', ['id' => 42])
 */
function route(string $name, array $params = [], array $query = []): string
{
    /** @var Router $router */
    $router = app()->make('router');

    return $router->url($name, $params, $query);
}

/**
 * Build an absolute path within the project.
 *
 * Example:
 *   base_path('storage/logs/app.log')
 */
function base_path(string $path = ''): string
{
    $base = app()->basePath();
    $path = ltrim($path, '/');

    return $path === '' ? $base : $base . '/' . $path;
}

/**
 * Render a view template and return its HTML as a string.
 *
 * Example:
 *   return view('home', ['name' => 'Lawrence']);
 */
function view(string $name, array $data = []): string
{
    /** @var ViewFactory $factory */
    $factory = app()->make('view');

    return $factory->make($name, $data);
}

/**
 * Optional convenience wrapper: return a View object.
 * This is useful if you want to attach headers/status before turning into Response.
 */
function view_object(string $name, array $data = [], int $status = 200, array $headers = []): View
{
    return new View(view($name, $data), $status, $headers);
}

/**
 * -------------------------------------------------------------------------
 * Session + CSRF helpers (security)
 * -------------------------------------------------------------------------
 */

/**
 * Get the session manager service.
 */
function session(): SessionManager
{
    /** @var SessionManager $session */
    $session = app()->make('session');
    return $session;
}

/**
 * Get or generate the current CSRF token.
 */
function csrf_token(): string
{
    $token = (string) session()->get('_token', '');

    if ($token === '') {
        $token = bin2hex(random_bytes(32));
        session()->put('_token', $token);
    }

    return $token;
}

/**
 * Create a hidden input field containing the CSRF token for HTML forms.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/**
 * -------------------------------------------------------------------------
 * Database helpers
 * -------------------------------------------------------------------------
 */

/**
 * Get a database connection.
 *
 * Example:
 *   $rows = db()->select('SELECT * FROM users WHERE id = ?', [$id]);
 */
function db(?string $connection = null): Connection
{
    /** @var DatabaseManager $db */
    $db = app()->make('db');

    return $db->connection($connection);
}
