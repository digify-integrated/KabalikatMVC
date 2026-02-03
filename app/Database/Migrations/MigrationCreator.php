<?php
declare(strict_types=1);

namespace App\Database\Migrations;

use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * MigrationCreator
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This class generates new migration files automatically, so developers do not
 * have to create the file manually.
 *
 * The migration file name contains a timestamp to keep migrations ordered.
 *
 * Example command:
 *   php artisan make:migration create_users_table
 *
 * Output file:
 *   database/migrations/2026_02_03_203012_123456_create_users_table.php
 */
final class MigrationCreator
{
    private string $path;

    public function __construct(string $path)
    {
        $this->path = rtrim(str_replace('\\', '/', $path), '/');
    }

    /**
     * Create a migration file and return the full file path.
     */
    public function create(string $name): string
    {
        $name = $this->sanitizeName($name);

        // Timestamp includes microseconds to reduce collisions
        $dt = new \DateTimeImmutable();
        $timestamp = $dt->format('Y_m_d_His_u');

        $fileName = $timestamp . '_' . $name . '.php';
        $fullPath = $this->path . '/' . $fileName;

        $this->ensureDirectoryExists($this->path);

        if (file_exists($fullPath)) {
            throw new RuntimeException("Migration already exists: {$fileName}");
        }

        $stub = $this->stub();

        $written = file_put_contents($fullPath, $stub, LOCK_EX);
        if ($written === false) {
            throw new RuntimeException("Unable to write migration file: {$fullPath}");
        }

        return $fullPath;
    }

    /**
     * Clean and validate the migration name.
     *
     * Accepts:
     * - "create users table"
     * - "create_users_table"
     *
     * Converts to safe snake_case file name.
     */
    private function sanitizeName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\s+/', '_', $name) ?? $name;
        $name = strtolower($name);
        $name = preg_replace('/[^a-z0-9_]+/', '', $name) ?? $name;

        if ($name === '' || strlen($name) < 3) {
            throw new RuntimeException('Migration name is invalid.');
        }

        return $name;
    }

    /**
     * Ensure migrations directory exists.
     */
    private function ensureDirectoryExists(string $dir): void
    {
        if (is_dir($dir)) {
            return;
        }

        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create migrations directory: {$dir}");
        }
    }

    /**
     * The migration file template.
     *
     * We return an anonymous class implementing Migration to keep it simple and explicit.
     */
    private function stub(): string
    {
        return <<<PHP
<?php
declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrations\Migration;

return new class implements Migration
{
    public function up(Connection \$db): void
    {
        // Apply changes here.
        //
        // Example (MySQL / MariaDB):
        // \$db->statement("CREATE TABLE IF NOT EXISTS users (
        //   id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        //   name VARCHAR(255) NOT NULL,
        //   created_at TIMESTAMP NULL DEFAULT NULL,
        //   updated_at TIMESTAMP NULL DEFAULT NULL
        // ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Example (SQLite):
        // \$db->statement("CREATE TABLE IF NOT EXISTS users (
        //   id INTEGER PRIMARY KEY AUTOINCREMENT,
        //   name TEXT NOT NULL
        // )");
    }

    public function down(Connection \$db): void
    {
        // Undo changes here.
        //
        // Example:
        // \$db->statement("DROP TABLE IF EXISTS users");
    }
};

PHP;
    }
}
