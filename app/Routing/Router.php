<?php
declare(strict_types=1);

namespace App\Routing;

use App\Exceptions\HttpException;
use App\Exceptions\NotFoundHttpException;
use App\Http\Request;
use App\Http\Response;

/**
 * -------------------------------------------------------------------------
 * Router
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * The router is like a "map" of your website or API.
 * It connects URLs to the code that should run.
 *
 * Example:
 *   GET /about  -> showAboutPage()
 *   GET /users/{id} -> showUserProfile(id)
 *
 * This router supports:
 * - Static routes:  /about
 * - Dynamic routes: /users/{id}
 * - Route groups: prefix + middleware + name prefix
 * - Named routes: route('users.show', ['id'=>42])
 *
 * Matching happens in this order:
 * 1) Exact match (fast)
 * 2) Dynamic match (regex)
 * 3) If path exists but method does not, return 405 Method Not Allowed
 * 4) Otherwise return 404 Not Found
 */
final class Router
{
    /**
     * Exact match routes.
     * @var array<string, array<string, Route>>
     */
    private array $staticRoutes = [];

    /**
     * Dynamic routes per method.
     * @var array<string, Route[]>
     */
    private array $dynamicRoutes = [];

    /**
     * Name => Route
     * @var array<string, Route>
     */
    private array $namedRoutes = [];

    /**
     * Stack of group attributes.
     * @var array<int, array{prefix:string, middleware:string[], as:string}>
     */
    private array $groupStack = [];

    // ---------------------------------------------------------------------
    // Route registration
    // ---------------------------------------------------------------------

    public function get(string $uri, callable $handler): Route
    {
        return $this->addRoute(['GET'], $uri, $handler);
    }

    public function post(string $uri, callable $handler): Route
    {
        return $this->addRoute(['POST'], $uri, $handler);
    }

    public function put(string $uri, callable $handler): Route
    {
        return $this->addRoute(['PUT'], $uri, $handler);
    }

    public function patch(string $uri, callable $handler): Route
    {
        return $this->addRoute(['PATCH'], $uri, $handler);
    }

    public function delete(string $uri, callable $handler): Route
    {
        return $this->addRoute(['DELETE'], $uri, $handler);
    }

    /**
     * Register a route that responds to multiple methods.
     *
     * @param string[] $methods
     */
    public function match(array $methods, string $uri, callable $handler): Route
    {
        return $this->addRoute($methods, $uri, $handler);
    }

    /**
     * Register a route that responds to common methods.
     */
    public function any(string $uri, callable $handler): Route
    {
        return $this->addRoute(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], $uri, $handler);
    }

    /**
     * Group routes with shared attributes:
     * - prefix (URL prefix)
     * - middleware (applied to all routes inside)
     * - as (name prefix for named routes)
     *
     * @param array{prefix?:string, middleware?:string[]|string, as?:string} $attributes
     */
    public function group(array $attributes, callable $callback): void
    {
        $parent = $this->currentGroupAttributes();

        $prefix = $this->mergePrefix($parent['prefix'], (string) ($attributes['prefix'] ?? ''));

        $mw = $attributes['middleware'] ?? [];
        $mwList = is_array($mw) ? $mw : [$mw];
        $middleware = array_values(array_unique(array_merge($parent['middleware'], array_map('strval', $mwList))));

        $as = (string) ($attributes['as'] ?? '');
        $namePrefix = $parent['as'] . $as;

        $this->groupStack[] = [
            'prefix' => $prefix,
            'middleware' => $middleware,
            'as' => $namePrefix,
        ];

        $callback($this);

        array_pop($this->groupStack);
    }

    // ---------------------------------------------------------------------
    // Matching (for middleware pipeline)
    // ---------------------------------------------------------------------

    /**
     * Match request to a route WITHOUT executing the handler.
     *
     * @throws NotFoundHttpException (404)
     * @throws HttpException (405)
     */
    public function matchRequest(Request $request): RouteMatch
    {
        $method = strtoupper($request->method());
        $path = $request->path();

        // 1) Static exact match
        if (isset($this->staticRoutes[$method][$path])) {
            return new RouteMatch($this->staticRoutes[$method][$path], []);
        }

        // 2) Dynamic match
        foreach ($this->dynamicRoutes[$method] ?? [] as $route) {
            $regex = $route->compiledRegex();
            if ($regex === null) {
                continue;
            }

            $matches = [];
            if (preg_match($regex, $path, $matches) === 1) {
                $params = [];
                foreach ($route->paramNames() as $name) {
                    if (isset($matches[$name]) && is_string($matches[$name])) {
                        $params[$name] = $matches[$name];
                    }
                }

                return new RouteMatch($route, $params);
            }
        }

        // 3) If path exists for other methods, return 405 and include Allow header list.
        $allowed = $this->allowedMethodsForPath($path);
        if ($allowed !== []) {
            // We throw an HttpException with status 405.
            // The Kernel/Handler can set the Allow header (see integration note below).
            $e = new HttpException(405, 'Method Not Allowed');
            $e->setHeaders(['Allow' => implode(', ', $allowed)]);
            throw $e;
        }

        // 4) Not found
        throw new NotFoundHttpException("Route not found: {$method} {$path}");
    }

    /**
     * Legacy dispatch: match + execute immediately (no middleware).
     * Kernel no longer uses this, but it is kept for backwards compatibility.
     */
    public function dispatch(Request $request): Response
    {
        $match = $this->matchRequest($request);
        $request->setRouteParams($match->params());

        $result = ($match->route()->handler())($request);

        return $this->toResponse($result);
    }

    // ---------------------------------------------------------------------
    // Named routes
    // ---------------------------------------------------------------------

    /**
     * Generate a URL by route name.
     *
     * @param array<string, scalar> $params
     * @param array<string, scalar> $query
     */
    public function url(string $name, array $params = [], array $query = []): string
    {
        $route = $this->namedRoutes[$name] ?? null;
        if (!$route instanceof Route) {
            throw new HttpException(500, "Named route not found: {$name}");
        }

        $uri = $route->uri();

        // Replace {param} placeholders
        $url = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            function (array $m) use ($params, $name): string {
                $key = $m[1];
                if (!array_key_exists($key, $params)) {
                    throw new HttpException(500, "Missing parameter '{$key}' for route '{$name}'");
                }
                return rawurlencode((string) $params[$key]);
            },
            $uri
        );

        $url = is_string($url) ? $url : $uri;

        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    /**
     * Register a named route in the name lookup table.
     */
    public function registerNamedRoute(Route $route): void
    {
        $name = $route->getName();
        if ($name === null || $name === '') {
            return;
        }

        $this->namedRoutes[$name] = $route;
    }

    /**
     * Debug/introspection helper.
     *
     * @return Route[]
     */
    public function routes(): array
    {
        $all = [];

        foreach ($this->staticRoutes as $map) {
            foreach ($map as $route) {
                $all[] = $route;
            }
        }

        foreach ($this->dynamicRoutes as $routes) {
            foreach ($routes as $route) {
                $all[] = $route;
            }
        }

        return $all;
    }

    // ---------------------------------------------------------------------
    // Internal
    // ---------------------------------------------------------------------

    /**
     * @param string[] $methods
     */
    private function addRoute(array $methods, string $uri, callable $handler): Route
    {
        $group = $this->currentGroupAttributes();

        $uri = $this->applyGroupPrefix($uri, $group['prefix']);

        $route = new Route($methods, $uri, $handler);

        // Inject router + name prefix so Route::name() can register correctly
        $route->setRouter($this);
        $route->setNamePrefix($group['as']);

        // Apply group middleware (if any)
        if ($group['middleware'] !== []) {
            $route->middleware($group['middleware']);
        }

        // Store route per method
        foreach ($route->methods() as $method) {
            if ($route->isDynamic()) {
                $this->dynamicRoutes[$method][] = $route;
            } else {
                $this->staticRoutes[$method][$route->uri()] = $route;
            }
        }

        return $route;
    }

    private function toResponse(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        if (is_array($result)) {
            return Response::json($result);
        }

        if (is_string($result)) {
            return Response::html($result);
        }

        return Response::html('500 Server Error', 500);
    }

    /**
     * @return array{prefix:string, middleware:string[], as:string}
     */
    private function currentGroupAttributes(): array
    {
        if ($this->groupStack === []) {
            return ['prefix' => '', 'middleware' => [], 'as' => ''];
        }

        return $this->groupStack[array_key_last($this->groupStack)];
    }

    private function applyGroupPrefix(string $uri, string $prefix): string
    {
        $uri = $this->normalizePath($uri);

        if ($prefix === '' || $prefix === '/') {
            return $uri;
        }

        $prefix = $this->normalizePath($prefix);
        if ($prefix === '/') {
            return $uri;
        }

        if ($uri === '/') {
            return $prefix;
        }

        return rtrim($prefix, '/') . $uri;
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

    private function mergePrefix(string $parent, string $child): string
    {
        $parent = $this->normalizePath($parent === '' ? '/' : $parent);
        $child = trim($child);

        if ($child === '') {
            return $parent === '/' ? '' : $parent;
        }

        $child = $this->normalizePath($child);

        if ($parent === '/') {
            return $child === '/' ? '' : $child;
        }

        if ($child === '/') {
            return $parent === '/' ? '' : $parent;
        }

        return rtrim($parent, '/') . $child;
    }

    /**
     * Determine which methods exist for a given path across all routes (static + dynamic).
     *
     * @return string[]
     */
    private function allowedMethodsForPath(string $path): array
    {
        $allowed = [];

        // Static
        foreach ($this->staticRoutes as $method => $map) {
            if (isset($map[$path])) {
                $allowed[] = $method;
            }
        }

        // Dynamic
        foreach ($this->dynamicRoutes as $method => $routes) {
            foreach ($routes as $route) {
                $regex = $route->compiledRegex();
                if ($regex !== null && preg_match($regex, $path) === 1) {
                    $allowed[] = $method;
                }
            }
        }

        $allowed = array_values(array_unique($allowed));
        sort($allowed);

        return $allowed;
    }
}
