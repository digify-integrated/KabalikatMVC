<?php
declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * DatabaseManager
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This class is responsible for creating and reusing database connections.
 *
 * Why do we need it?
 * - Opening a database connection is expensive.
 * - We want to open it once, then reuse it throughout the request.
 *
 * Example:
 *   $db = db(); // returns a Connection instance
 *   $rows = $db->select('SELECT * FROM users');
 */
final class DatabaseManager
{
    /**
     * Cached connections, keyed by connection name (e.g. "mysql", "sqlite").
     *
     * @var array<string, Connection>
     */
    private array $connections = [];

    /**
     * Get a connection by name. If no name is provided, uses the default connection.
     */
    public function connection(?string $name = null): Connection
    {
        $name = $name ?: (string) config('database.default', 'mysql');

        if (isset($this->connections[$name])) {
            return $this->connections[$name];
        }

        $connections = (array) config('database.connections', []);
        if (!isset($connections[$name]) || !is_array($connections[$name])) {
            throw new RuntimeException("Database connection not configured: {$name}");
        }

        $pdo = $this->createPdo($name, $connections[$name]);
        $conn = new Connection($pdo);

        $this->connections[$name] = $conn;

        return $conn;
    }

    /**
     * Create the PDO object based on the connection configuration.
     *
     * @param array<string, mixed> $cfg
     */
    private function createPdo(string $name, array $cfg): PDO
    {
        $driver = strtolower((string) ($cfg['driver'] ?? ''));
        if ($driver === '') {
            throw new RuntimeException("Database driver missing for connection: {$name}");
        }

        $options = $this->buildPdoOptions($cfg);

        return match ($driver) {
            'sqlite' => $this->createSqlitePdo($name, $cfg, $options),
            'mysql'  => $this->createMysqlPdo($name, $cfg, $options),
            default  => throw new RuntimeException("Unsupported database driver '{$driver}' for connection: {$name}"),
        };
    }

    /**
     * Build PDO options with secure defaults, allowing user overrides.
     *
     * @param array<string, mixed> $cfg
     * @return array<int, mixed>
     */
    private function buildPdoOptions(array $cfg): array
    {
        $options = $this->defaultPdoOptions();

        $userOptions = $cfg['options'] ?? [];
        if (is_array($userOptions)) {
            foreach ($userOptions as $k => $v) {
                $options[$k] = $v; // user overrides default
            }
        }

        return $options;
    }

    /**
     * Create a SQLite PDO connection.
     *
     * @param array<string, mixed> $cfg
     * @param array<int, mixed> $options
     */
    private function createSqlitePdo(string $name, array $cfg, array $options): PDO
    {
        $database = (string) ($cfg['database'] ?? '');
        if ($database === '') {
            throw new RuntimeException("SQLite database path missing for connection: {$name}");
        }

        // Ensure directory exists when using file-based SQLite.
        // Example path: /database/database.sqlite
        $dir = dirname($database);
        if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        // If the file does not exist, create it (SQLite will also create it on connect).
        if (!is_file($database)) {
            @touch($database);
        }

        $dsn = 'sqlite:' . $database;

        return new PDO($dsn, null, null, $options);
    }

    /**
     * Create a MySQL/MariaDB PDO connection and apply optional session settings.
     *
     * @param array<string, mixed> $cfg
     * @param array<int, mixed> $options
     */
    private function createMysqlPdo(string $name, array $cfg, array $options): PDO
    {
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (int) ($cfg['port'] ?? 3306);
        $database = (string) ($cfg['database'] ?? '');
        $username = (string) ($cfg['username'] ?? '');
        $password = (string) ($cfg['password'] ?? '');
        $charset = (string) ($cfg['charset'] ?? 'utf8mb4');

        if ($database === '') {
            throw new RuntimeException("MySQL database name missing for connection: {$name}");
        }

        // charset is included in the DSN which is the recommended approach.
        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";

        $pdo = new PDO($dsn, $username, $password, $options);

        // Optional: strict mode + timezone
        $strict = (bool) ($cfg['strict'] ?? true);
        $timezone = $cfg['timezone'] ?? null;
        $timezone = is_string($timezone) && trim($timezone) !== '' ? trim($timezone) : null;

        $initStatements = [];

        if ($strict) {
            // Strict mode helps prevent silent data corruption.
            // This is a reasonable baseline similar to Laravel defaults.
            $initStatements[] = "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'";
        }

        if ($timezone !== null) {
            // Prefer offsets like "+00:00" unless MySQL timezone tables are loaded.
            $initStatements[] = "SET time_zone = " . $pdo->quote($timezone);
        }

        if ($initStatements !== []) {
            $pdo->exec(implode('; ', $initStatements));
        }

        return $pdo;
    }

    /**
     * Secure and sensible PDO defaults.
     *
     * @return array<int, mixed>
     */
    private function defaultPdoOptions(): array
    {
        return [
            // Throw exceptions on errors (required for safe error handling)
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            // Return results as associative arrays by default
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            // Security + correctness: use native prepared statements if supported
            PDO::ATTR_EMULATE_PREPARES => false,

            // Keep numeric types and strings consistent where supported
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];
    }
}
