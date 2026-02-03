<?php
declare(strict_types=1);

namespace App\Foundation;

use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * Application Container
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * Think of this class as a "shared toolbox" for the entire framework.
 * When the framework needs something important (like the Router, Database,
 * or Session manager), it asks this container for it.
 *
 * Why do we need this?
 * - So we create a service once and reuse it everywhere
 * - So different parts of the framework don’t have to know how to build things
 * - So bootstrapping stays organized and predictable
 *
 * Example:
 *   $app->instance('db', new DatabaseManager());
 *   $db = $app->make('db');
 *
 * This is intentionally minimal for now (Phase 10 hardening).
 * Later, if desired, we can extend it to support:
 * - factories (lazy creation)
 * - auto-wiring (reflection-based dependency resolution)
 * - configuration-based bindings
 */
final class Application
{
    /**
     * Absolute path to the project root folder.
     * Example: C:/xampp/htdocs/KabalikatMVC
     */
    private string $basePath;

    /**
     * Storage for shared services ("instances") registered in the container.
     *
     * Key is typically a simple string like "db" or "kernel",
     * but can also be a class name string like DatabaseManager::class.
     *
     * @var array<string, mixed>
     */
    private array $instances = [];

    public function __construct(string $basePath)
    {
        $this->basePath = rtrim($basePath, '/');
    }

    /**
     * Build an absolute path inside the project.
     *
     * Example:
     *   $app->basePath('config/app.php')
     *   -> C:/xampp/htdocs/KabalikatMVC/config/app.php
     */
    public function basePath(string $path = ''): string
    {
        $path = ltrim($path, '/');

        return $path === ''
            ? $this->basePath
            : $this->basePath . '/' . $path;
    }

    /**
     * Same as basePath(), but more explicit for readability in some codebases.
     * Keeping basePath() because it is already used widely.
     */
    public function getBasePath(string $path = ''): string
    {
        return $this->basePath($path);
    }

    /**
     * Register a shared service instance into the container.
     *
     * Example:
     *   $app->instance('config', $configRepository);
     *
     * Once registered, it can be retrieved anywhere using:
     *   $app->make('config')
     */
    public function instance(string $key, mixed $value): void
    {
        $this->instances[$key] = $value;
    }

    /**
     * Alias of instance(), but the name communicates intent:
     * "this object should be shared as a single instance".
     *
     * This does NOT add new behavior—only readability.
     */
    public function singleton(string $key, mixed $value): void
    {
        $this->instance($key, $value);
    }

    /**
     * Retrieve an instance from the container.
     *
     * If the key does not exist, we throw a clear error to help debugging.
     */
    public function make(string $key): mixed
    {
        if (!array_key_exists($key, $this->instances)) {
            $available = $this->keys();

            // Provide a helpful error message for developers.
            $hint = $available === []
                ? 'No services are registered yet.'
                : 'Available keys: ' . implode(', ', $available);

            throw new RuntimeException("Container binding not found: {$key}. {$hint}");
        }

        return $this->instances[$key];
    }

    /**
     * Check if a key exists in the container.
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->instances);
    }

    /**
     * List all currently registered keys.
     *
     * Helpful for debugging and writing documentation.
     *
     * @return string[]
     */
    public function keys(): array
    {
        $keys = array_keys($this->instances);
        sort($keys);
        return $keys;
    }

    /**
     * Remove a service from the container.
     *
     * Useful for test scenarios when you want to reset a service.
     */
    public function forget(string $key): void
    {
        unset($this->instances[$key]);
    }
}
