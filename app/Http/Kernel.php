<?php
declare(strict_types=1);

namespace App\Http;

use App\Contracts\Http\Middleware as MiddlewareContract;
use App\Foundation\Application;
use App\Http\Middleware\Auth;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\VerifyCsrfToken;
use App\Routing\RouteMatch;
use App\Routing\Router;
use Closure;
use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * HTTP Kernel
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This is the main "request pipeline" of the application.
 *
 * For every web request:
 * 1) Load routes
 * 2) Find which route matches
 * 3) Run middleware (global + route-specific)
 * 4) Execute the route handler (controller/closure)
 * 5) Return a Response
 *
 * Middleware are like security/processing layers:
 * - Start session
 * - Trim request strings
 * - Verify CSRF token
 */
final class Kernel
{
    private Application $app;

    /**
     * Global middleware (runs for every request).
     *
     * @var array<int, class-string<MiddlewareContract>>
     */
    private array $middleware = [
        StartSession::class,
        TrimStrings::class,
        VerifyCsrfToken::class,
    ];

    /**
     * Route middleware aliases (Laravel-like).
     *
     * Example:
     *   ->middleware('auth')
     *
     * @var array<string, class-string<MiddlewareContract>>
     */
    private array $routeMiddleware = [
        'auth' => Auth::class,
    ];

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /**
     * Handle one incoming request and return a response.
     */
    public function handle(Request $request): Response
    {
        $router = new Router();
        $this->app->instance('router', $router);

        // Load route definitions
        $routesFile = $this->app->basePath('routes/web.php');
        if (is_file($routesFile)) {
            require $routesFile;
        }

        // Match route (no handler execution yet)
        $match = $router->matchRequest($request);

        // Attach params to request
        $request->setRouteParams($match->params());

        // Build middleware pipeline: global -> route -> handler
        $middlewareClasses = array_merge(
            $this->middleware,
            $this->resolveRouteMiddleware($match)
        );

        $destination = function (Request $req) use ($match): Response {
            $result = ($match->route()->handler())($req);
            return $this->toResponse($result);
        };

        $pipeline = $this->buildPipeline($middlewareClasses, $destination);

        $response = $pipeline($request);

        // Environment-aware baseline header
        $env = (string) config('app.env', 'local');
        $debug = (bool) config('app.debug', false);

        if ($env === 'production' && !$debug) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    /**
     * Build a middleware pipeline (onion model).
     *
     * @param array<int, class-string<MiddlewareContract>> $middlewareClasses
     * @param Closure(Request):Response $destination
     * @return Closure(Request):Response
     */
    private function buildPipeline(array $middlewareClasses, Closure $destination): Closure
    {
        $next = $destination;

        // Reverse order so the first middleware runs first.
        for ($i = count($middlewareClasses) - 1; $i >= 0; $i--) {
            $middlewareClass = $middlewareClasses[$i];

            $next = function (Request $request) use ($middlewareClass, $next): Response {
                $middleware = $this->instantiateMiddleware($middlewareClass);
                return $middleware->handle($request, $next);
            };
        }

        return $next;
    }

    /**
     * Instantiate middleware.
     *
     * Later we can upgrade this to resolve middleware through the container,
     * so middleware can accept dependencies in their constructors.
     *
     * @param class-string<MiddlewareContract> $class
     */
    private function instantiateMiddleware(string $class): MiddlewareContract
    {
        $instance = new $class();

        if (!$instance instanceof MiddlewareContract) {
            throw new RuntimeException("Invalid middleware: {$class}");
        }

        return $instance;
    }

    /**
     * Resolve route middleware aliases into class names.
     *
     * @return array<int, class-string<MiddlewareContract>>
     */
    private function resolveRouteMiddleware(RouteMatch $match): array
    {
        $resolved = [];

        foreach ($match->route()->getMiddleware() as $aliasOrClass) {
            $aliasOrClass = trim((string) $aliasOrClass);
            if ($aliasOrClass === '') {
                continue;
            }

            if (isset($this->routeMiddleware[$aliasOrClass])) {
                $resolved[] = $this->routeMiddleware[$aliasOrClass];
                continue;
            }

            // Allow full class name middleware usage too.
            $resolved[] = $aliasOrClass;
        }

        return $resolved;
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
}
