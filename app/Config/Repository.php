<?php
declare(strict_types=1);

namespace App\Config;

/**
 * -------------------------------------------------------------------------
 * Configuration Repository
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * "Configuration" is a collection of settings that control how the application runs.
 * Examples:
 *   - App name
 *   - Environment mode (local/production)
 *   - Database connection credentials
 *   - View paths and compiled cache directory
 *
 * This repository loads configuration from /config/*.php files.
 * Each config file returns an array.
 *
 * Example:
 *   config/app.php returns ['name' => 'My App', 'env' => 'local']
 *
 * Then you can access values using dot notation:
 *   config('app.name') -> 'My App'
 *   config('database.connections.mysql.host') -> '127.0.0.1'
 */
final class Repository
{
    /**
     * All loaded config items.
     *
     * @var array<string, mixed>
     */
    private array $items = [];

    /**
     * Load all config files from a directory.
     *
     * - Each file must return an array
     * - The filename (without .php) becomes the root key
     *
     * Example:
     *   config/app.php      -> stored under "app"
     *   config/database.php -> stored under "database"
     */
    public function loadFromDirectory(string $configPath): void
    {
        $configPath = rtrim(str_replace('\\', '/', $configPath), '/');

        if (!is_dir($configPath)) {
            return;
        }

        $files = glob($configPath . '/*.php');
        if ($files === false) {
            return;
        }

        // Deterministic load order (useful for debugging, testing, and consistency)
        sort($files);

        foreach ($files as $file) {
            $name = basename($file, '.php');

            // Each config file should return an array.
            $data = require $file;

            if (is_array($data)) {
                $this->items[$name] = $data;
            }
        }
    }

    /**
     * Get a config value using dot notation (e.g. "app.name").
     *
     * If the key is missing, $default is returned.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $key = trim($key);

        if ($key === '') {
            return $default;
        }

        $segments = array_values(array_filter(
            array_map('trim', explode('.', $key)),
            static fn(string $s): bool => $s !== ''
        ));

        if ($segments === []) {
            return $default;
        }

        $value = $this->items;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * Check whether a config key exists (dot notation supported).
     */
    public function has(string $key): bool
    {
        $missingSentinel = new \stdClass();
        return $this->get($key, $missingSentinel) !== $missingSentinel;
    }

    /**
     * Set config at runtime (useful for tests and overrides).
     *
     * Example:
     *   $config->set('app.debug', true);
     */
    public function set(string $key, mixed $value): void
    {
        $key = trim($key);
        if ($key === '') {
            return;
        }

        $segments = array_values(array_filter(
            array_map('trim', explode('.', $key)),
            static fn(string $s): bool => $s !== ''
        ));

        if ($segments === []) {
            return;
        }

        $ref =& $this->items;

        foreach ($segments as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref =& $ref[$segment];
        }

        $ref = $value;
    }

    /**
     * Typed helpers (optional but useful for clarity).
     * These reduce the chance of subtle casting bugs.
     */
    public function getString(string $key, string $default = ''): string
    {
        $v = $this->get($key, $default);
        return is_string($v) ? $v : (string) $v;
    }

    public function getInt(string $key, int $default = 0): int
    {
        $v = $this->get($key, $default);
        return is_int($v) ? $v : (int) $v;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $v = $this->get($key, $default);
        return is_bool($v) ? $v : (bool) $v;
    }

    /**
     * @return array<string, mixed>
     */
    public function getArray(string $key, array $default = []): array
    {
        $v = $this->get($key, $default);
        return is_array($v) ? $v : $default;
    }

    /**
     * Return the entire config structure (debugging/testing only).
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->items;
    }
}
