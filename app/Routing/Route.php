<?php
declare(strict_types=1);

namespace App\Routing;

use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * Route
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * A "route" is a rule that says:
 *   "When someone visits this URL using this HTTP method,
 *    run this function (handler) to generate the response."
 *
 * Examples:
 * - GET  /               -> show home page
 * - GET  /users/{id}     -> show user profile (id is dynamic)
 * - POST /users          -> create a new user
 *
 * This Route object stores:
 * - HTTP methods allowed
 * - the URL pattern
 * - the handler (code to run)
 * - optional middleware (security/filters)
 * - optional name (for URL generation like route('users.show', ['id'=>5]))
 */
final class Route
{
    /**
     * Allowed HTTP methods for this framework.
     */
    private const ALLOWED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    /**
     * @var string[]
     */
    private array $methods;

    private string $uri;

    /**
     * @var callable
     */
    private $handler;

    private ?string $name = null;

    /**
     * Middleware aliases or class names attached to this route.
     *
     * @var string[]
     */
    private array $middleware = [];

    private bool $isDynamic = false;

    private ?string $compiledRegex = null;

    /**
     * Names of dynamic parameters in the URI (e.g., {id}, {slug})
     *
     * @var string[]
     */
    private array $paramNames = [];

    /**
     * Route group name prefix (e.g., "admin.")
     */
    private string $namePrefix = '';

    /**
     * Router reference (injected) so Route::name() can register with Router.
     */
    private ?Router $router = null;

    /**
     * @param string[] $methods
     */
    public function __construct(array $methods, string $uri, callable $handler)
    {
        $this->methods = $this->normalizeMethods($methods);
        $this->uri = $this->normalizePath($uri);
        $this->handler = $handler;

        $this->compileIfDynamic();
    }

    /**
     * Router injects itself so Route::name() can register named routes.
     */
    public function setRouter(?Router $router): void
    {
        $this->router = $router;
    }

    /**
     * Router injects group name prefix (e.g., "admin.").
     */
    public function setNamePrefix(string $prefix): void
    {
        $this->namePrefix = $prefix;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    /**
     * @return string[]
     */
    public function methods(): array
    {
        return $this->methods;
    }

    public function handler(): callable
    {
        return $this->handler;
    }

    /**
     * Set or get route name.
     *
     * Usage:
     *   $router->get('/users/{id}', ...)->name('users.show');
     *
     * Route groups with 'as' prefix:
     *   ->group(['as' => 'admin.'], fn($r) => $r->get(...)->name('dashboard'))
     * becomes:
     *   admin.dashboard
     */
    public function name(?string $name = null): self
    {
        if ($name !== null) {
            $name = trim($name);
            if ($name === '') {
                throw new RuntimeException('Route name cannot be empty.');
            }

            $fullName = $this->namePrefix . $name;
            $this->name = $fullName;

            // Register into router for URL generation
            if ($this->router instanceof Router) {
                $this->router->registerNamedRoute($this);
            }
        }

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Attach middleware to this route.
     *
     * Example:
     *   ->middleware('auth')
     *   ->middleware([Auth::class, 'throttle'])
     *
     * @param string[]|string $middleware
     */
    public function middleware(array|string $middleware): self
    {
        $items = is_array($middleware) ? $middleware : [$middleware];

        foreach ($items as $mw) {
            $mw = trim((string) $mw);
            if ($mw !== '') {
                $this->middleware[] = $mw;
            }
        }

        $this->middleware = array_values(array_unique($this->middleware));

        return $this;
    }

    /**
     * @return string[]
     */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    public function isDynamic(): bool
    {
        return $this->isDynamic;
    }

    public function compiledRegex(): ?string
    {
        return $this->compiledRegex;
    }

    /**
     * @return string[]
     */
    public function paramNames(): array
    {
        return $this->paramNames;
    }

    // ---------------------------------------------------------------------
    // Internal helpers
    // ---------------------------------------------------------------------

    /**
     * @param string[] $methods
     * @return string[]
     */
    private function normalizeMethods(array $methods): array
    {
        $out = [];

        foreach ($methods as $m) {
            $m = strtoupper(trim((string) $m));
            if ($m === '') {
                continue;
            }
            if (!in_array($m, self::ALLOWED_METHODS, true)) {
                throw new RuntimeException("Unsupported HTTP method: {$m}");
            }
            $out[] = $m;
        }

        $out = array_values(array_unique($out));

        if ($out === []) {
            throw new RuntimeException('Route must have at least one HTTP method.');
        }

        return $out;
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

    /**
     * If the URI contains {param} segments, convert it into a regex.
     * Example:
     *   /users/{id} becomes #^/users/(?P<id>[^/]+)$#u
     */
    private function compileIfDynamic(): void
    {
        if (!str_contains($this->uri, '{')) {
            $this->isDynamic = false;
            return;
        }

        $this->isDynamic = true;

        $seen = [];

        $pattern = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            function (array $m) use (&$seen): string {
                $name = $m[1];

                // Prevent duplicate parameter names within one route.
                if (isset($seen[$name])) {
                    throw new RuntimeException("Duplicate route parameter name: {$name}");
                }

                $seen[$name] = true;
                $this->paramNames[] = $name;

                // Default rule: accept anything except slash.
                return '(?P<' . $name . '>[^/]+)';
            },
            $this->uri
        );

        $pattern = is_string($pattern) ? $pattern : $this->uri;

        $this->compiledRegex = '#^' . $pattern . '$#u';
    }
}
