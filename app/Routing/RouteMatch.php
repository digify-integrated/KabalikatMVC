<?php
declare(strict_types=1);

namespace App\Routing;

/**
 * -------------------------------------------------------------------------
 * RouteMatch
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * When a request comes in, the router searches for a matching route.
 * If it finds one, it returns:
 * - the Route that matched
 * - the extracted parameters (example: /users/42 -> ['id' => '42'])
 *
 * This object simply carries that match information safely.
 */
final class RouteMatch
{
    private Route $route;

    /**
     * @var array<string, string>
     */
    private array $params;

    /**
     * @param array<string, string> $params
     */
    public function __construct(Route $route, array $params)
    {
        $this->route = $route;
        $this->params = $params;
    }

    public function route(): Route
    {
        return $this->route;
    }

    /**
     * @return array<string, string>
     */
    public function params(): array
    {
        return $this->params;
    }
}
