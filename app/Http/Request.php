<?php
declare(strict_types=1);

namespace App\Http;

/**
 * -------------------------------------------------------------------------
 * Request
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * A Request represents what the browser (or API client) is asking your server to do.
 *
 * Example:
 * - Method: GET
 * - URL Path: /users/42
 * - Query: ?page=2
 * - Input: form fields or JSON body
 * - Headers: Content-Type, Authorization, etc.
 * - Cookies: session identifiers, preferences
 *
 * Why we store the data inside this object:
 * - It gives your app one consistent place to read request information
 * - It avoids reading from PHP "globals" everywhere
 *
 * Security note about client IP:
 * - By default we use REMOTE_ADDR (the direct connection)
 * - If you are behind a reverse proxy (Nginx, Cloudflare, etc.), you can enable
 *   trusted proxy mode via config('app.trusted_proxies', true)
 */
final class Request
{
    private string $method;
    private string $uri;
    private string $path;

    /**
     * @var array<string, string|string[]>
     */
    private array $headers;

    /**
     * Query string data (?a=1&b=2).
     * @var array<string, mixed>
     */
    private array $query;

    /**
     * Input data (POST fields and/or JSON body).
     * @var array<string, mixed>
     */
    private array $input;

    /**
     * @var array<string, mixed>
     */
    private array $cookies;

    /**
     * Raw uploaded files ($_FILES structure).
     * @var array<string, mixed>
     */
    private array $files;

    private ?string $ip;

    /**
     * Route parameters extracted from routes like /users/{id}
     *
     * @var array<string, string>
     */
    private array $routeParams = [];

    private function __construct(
        string $method,
        string $uri,
        string $path,
        array $headers,
        array $query,
        array $input,
        array $cookies,
        array $files,
        ?string $ip
    ) {
        $this->method  = strtoupper($method);
        $this->uri     = $uri;
        $this->path    = $path;
        $this->headers = $headers;
        $this->query   = $query;
        $this->input   = $input;
        $this->cookies = $cookies;
        $this->files   = $files;
        $this->ip      = $ip;
    }

    /**
     * Capture request data from PHP globals ($_SERVER, $_GET, $_POST, etc.).
     *
     * This is called once at the start of a request (see public/index.php).
     */
    public static function capture(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

        $headers = self::captureHeaders();

        /** @var array<string, mixed> $query */
        $query = is_array($_GET ?? null) ? $_GET : [];

        /** @var array<string, mixed> $cookies */
        $cookies = is_array($_COOKIE ?? null) ? $_COOKIE : [];

        /** @var array<string, mixed> $files */
        $files = is_array($_FILES ?? null) ? $_FILES : [];

        /** @var array<string, mixed> $input */
        $input = is_array($_POST ?? null) ? $_POST : [];

        // Merge JSON body into $input if the request declares itself as JSON.
        $contentType = (string) self::headerFromArray($headers, 'Content-Type', '');
        if (str_contains(strtolower($contentType), 'application/json')) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $input = array_merge($input, $decoded);
                }
            }
        }

        // Support HTTP method override (Laravel-style).
        // Useful for HTML forms that can only submit GET/POST.
        $override = self::headerFromArray($headers, 'X-HTTP-Method-Override', '');
        if ($override === '' && isset($input['_method']) && is_string($input['_method'])) {
            $override = $input['_method'];
        }
        if ($override !== '' && $method === 'POST') {
            $override = strtoupper(trim($override));
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        // Determine client IP safely (trusted proxies optional).
        $ip = self::determineClientIp($headers);

        return new self($method, $uri, $path, $headers, $query, $input, $cookies, $files, $ip);
    }

    /**
     * Determine the client IP address.
     *
     * Default:
     * - Uses REMOTE_ADDR (direct socket connection)
     *
     * Optional trusted proxy behavior:
     * - Enable in config: app.trusted_proxies = true
     * - Provide header names: app.trusted_proxy_headers = ['X-Forwarded-For', ...]
     *
     * IMPORTANT:
     * Never trust forwarded IP headers unless you control the proxy layer.
     *
     * @param array<string, string|string[]> $headers
     */
    private static function determineClientIp(array $headers): ?string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? null;
        if (!is_string($remote) || trim($remote) === '') {
            $remote = null;
        }

        // If config() is not loaded yet, fall back to safe default.
        $trusted = (bool) (function_exists('config') ? config('app.trusted_proxies', false) : false);
        if (!$trusted) {
            return $remote;
        }

        $headerList = function_exists('config')
            ? (array) config('app.trusted_proxy_headers', ['X-Forwarded-For'])
            : ['X-Forwarded-For'];

        foreach ($headerList as $headerName) {
            if (!is_string($headerName) || $headerName === '') {
                continue;
            }

            $raw = self::headerFromArray($headers, $headerName, '');
            if ($raw === '') {
                continue;
            }

            // X-Forwarded-For may contain a list: client, proxy1, proxy2
            $parts = array_map('trim', explode(',', $raw));
            foreach ($parts as $candidate) {
                if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        return $remote;
    }

    /**
     * @return array<string, string|string[]>
     */
    private static function captureHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $h = getallheaders();
            if (is_array($h)) {
                return $h;
            }
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                // HTTP_ACCEPT_LANGUAGE => ACCEPT-LANGUAGE
                $name = str_replace('_', '-', substr($key, 5));
                $headers[$name] = $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['Content-Type'] = $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['Content-Length'] = $_SERVER['CONTENT_LENGTH'];
        }

        return $headers;
    }

    /**
     * Get a header value from an array of headers (case-insensitive).
     *
     * @param array<string, string|string[]> $headers
     */
    private static function headerFromArray(array $headers, string $key, string $default): string
    {
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, $key) === 0) {
                return is_array($v) ? implode(', ', $v) : (string) $v;
            }
        }
        return $default;
    }

    // ---------------------------------------------------------------------
    // Basic request info
    // ---------------------------------------------------------------------

    public function method(): string
    {
        return $this->method;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    /**
     * Normalized path (always starts with "/", no trailing slash except root).
     */
    public function path(): string
    {
        return $this->normalizePath($this->path);
    }

    /**
     * @return array<string, string|string[]>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $key, ?string $default = null): ?string
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $key) === 0) {
                return is_array($v) ? implode(', ', $v) : (string) $v;
            }
        }
        return $default;
    }

    /**
     * True if the Content-Type indicates JSON.
     */
    public function isJson(): bool
    {
        $ct = (string) ($this->header('Content-Type') ?? '');
        return str_contains(strtolower($ct), 'application/json');
    }

    /**
     * True if the client likely expects JSON (Accept header).
     */
    public function expectsJson(): bool
    {
        $accept = (string) ($this->header('Accept') ?? '');
        return str_contains(strtolower($accept), 'application/json');
    }

    /**
     * Extract Bearer token from Authorization header, if present.
     * Example header: "Authorization: Bearer <token>"
     */
    public function bearerToken(): ?string
    {
        $auth = $this->header('Authorization');
        if (!is_string($auth) || $auth === '') {
            return null;
        }

        if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $auth, $m) === 1) {
            return trim($m[1]);
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // Input helpers
    // ---------------------------------------------------------------------

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->input[$key] ?? $default;
    }

    /**
     * Get a value from input first, then fallback to query string.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->input)) {
            return $this->input[$key];
        }

        return $this->query[$key] ?? $default;
    }

    /**
     * Get all input + query combined.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->input);
    }

    /**
     * Return only specific keys from the combined input.
     *
     * @param string[] $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $all = $this->all();
        $out = [];

        foreach ($keys as $k) {
            if (array_key_exists($k, $all)) {
                $out[$k] = $all[$k];
            }
        }

        return $out;
    }

    /**
     * Return everything except the provided keys.
     *
     * @param string[] $keys
     * @return array<string, mixed>
     */
    public function except(array $keys): array
    {
        $all = $this->all();
        foreach ($keys as $k) {
            unset($all[$k]);
        }
        return $all;
    }

    /**
     * Middleware may safely replace query data (e.g., TrimStrings).
     *
     * @param array<string, mixed> $query
     */
    public function replaceQuery(array $query): void
    {
        $this->query = $query;
    }

    /**
     * Middleware may safely replace input data (e.g., TrimStrings).
     *
     * @param array<string, mixed> $input
     */
    public function replaceInput(array $input): void
    {
        $this->input = $input;
    }

    /**
     * @return array<string, mixed>
     */
    public function queryAll(): array
    {
        return $this->query;
    }

    /**
     * @return array<string, mixed>
     */
    public function inputAll(): array
    {
        return $this->input;
    }

    // ---------------------------------------------------------------------
    // Cookies & files
    // ---------------------------------------------------------------------

    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function cookies(): array
    {
        return $this->cookies;
    }

    public function file(string $key, mixed $default = null): mixed
    {
        return $this->files[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function files(): array
    {
        return $this->files;
    }

    // ---------------------------------------------------------------------
    // Client info
    // ---------------------------------------------------------------------

    public function ip(): ?string
    {
        return $this->ip;
    }

    // ---------------------------------------------------------------------
    // Route parameters
    // ---------------------------------------------------------------------

    /**
     * @param array<string, string> $params
     */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    /**
     * @return array<string, string>
     */
    public function routeParams(): array
    {
        return $this->routeParams;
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
