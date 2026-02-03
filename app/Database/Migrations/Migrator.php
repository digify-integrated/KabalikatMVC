<?php
declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Connection;
use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * Migrator
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * The migrator is the tool that actually runs migration files.
 *
 * - migrate()  : runs all migrations that have NOT been run yet
 * - rollback() : undoes either the last batch or the last N migrations
 *
 * Why batches?
 * When you run migrate, all migrations run in that command execution
 * share the same "batch number". Rolling back the last batch undoes
 * only the most recently executed migrate command.
 */
final class Migrator
{
    private Connection $db;
    private MigrationRepository $repo;
    private string $migrationsPath;

    public function __construct(Connection $db, MigrationRepository $repo, string $migrationsPath)
    {
        $this->db = $db;
        $this->repo = $repo;
        $this->migrationsPath = rtrim(str_replace('\\', '/', $migrationsPath), '/');
    }

    /**
     * Run all pending migrations.
     *
     * @return array{ran: string[], skipped: string[], batch: int}
     */
    public function migrate(): array
    {
        $this->repo->ensureTable();

        $files = $this->getMigrationFiles();            // [name => path]
        $ran = $this->repo->getRanMigrations();         // ['2026_.._create_users_table', ...]
        $ranSet = array_fill_keys($ran, true);

        $pending = [];
        foreach ($files as $name => $path) {
            if (!isset($ranSet[$name])) {
                $pending[$name] = $path;
            }
        }

        if ($pending === []) {
            return ['ran' => [], 'skipped' => array_keys($files), 'batch' => $this->repo->getLastBatchNumber()];
        }

        $batch = $this->repo->getLastBatchNumber() + 1;
        $ranNow = [];

        $transactional = $this->shouldUseTransactions();

        foreach ($pending as $name => $path) {
            $migration = $this->resolveMigration($path);

            if ($transactional) {
                $this->db->transaction(function (Connection $db) use ($migration, $name, $batch): void {
                    $migration->up($db);
                    $this->repo->log($name, $batch);
                });
            } else {
                // MySQL/MariaDB-safe default: do not wrap DDL migrations in transactions
                $migration->up($this->db);
                $this->repo->log($name, $batch);
            }

            $ranNow[] = $name;
        }

        return ['ran' => $ranNow, 'skipped' => [], 'batch' => $batch];
    }

    /**
     * Rollback last batch or last N migrations (step).
     *
     * @return string[] rolled back migration names
     */
    public function rollback(?int $step = null): array
    {
        $this->repo->ensureTable();

        $files = $this->getMigrationFiles();

        $toRollback = [];
        if ($step !== null && $step > 0) {
            $toRollback = $this->repo->getLastNMigrations($step);
        } else {
            $toRollback = $this->repo->getLastBatchMigrations();
        }

        if ($toRollback === []) {
            return [];
        }

        $rolled = [];
        $transactional = $this->shouldUseTransactions();

        foreach ($toRollback as $name) {
            if (!isset($files[$name])) {
                throw new RuntimeException("Migration file not found for: {$name}");
            }

            $migration = $this->resolveMigration($files[$name]);

            if ($transactional) {
                $this->db->transaction(function (Connection $db) use ($migration, $name): void {
                    $migration->down($db);
                    $this->repo->delete($name);
                });
            } else {
                $migration->down($this->db);
                $this->repo->delete($name);
            }

            $rolled[] = $name;
        }

        return $rolled;
    }

    /**
     * Discover migration files and return a stable ordered map.
     *
     * @return array<string, string> [migrationName => fullPath]
     */
    public function getMigrationFiles(): array
    {
        if (!is_dir($this->migrationsPath)) {
            return [];
        }

        $files = glob($this->migrationsPath . '/*.php');
        if (!is_array($files)) {
            return [];
        }

        $map = [];
        foreach ($files as $file) {
            $base = basename($file, '.php');
            $map[$base] = $file;
        }

        // Sort to ensure deterministic run order.
        ksort($map);

        return $map;
    }

    /**
     * Load a migration file.
     *
     * Each migration file must return an instance of Migration.
     */
    private function resolveMigration(string $path): Migration
    {
        $migration = require $path;

        if (!$migration instanceof Migration) {
            throw new RuntimeException("Migration file must return a Migration instance: {$path}");
        }

        return $migration;
    }

    /**
     * Determine if migrations should run inside transactions.
     *
     * - SQLite: usually safe to use transactions for DDL
     * - MySQL/MariaDB: DDL often auto-commits, transactions may not behave reliably
     *
     * We allow configuration override via config/migrations.php.
     */
    private function shouldUseTransactions(): bool
    {
        // If explicitly set, honor it.
        $forced = config('migrations.transactional', null);
        if (is_bool($forced)) {
            return $forced;
        }

        // Auto decision by driver
        $default = (string) config('database.default', 'mysql');
        $connections = (array) config('database.connections', []);
        $cfg = $connections[$default] ?? [];
        $driver = is_array($cfg) ? (string) ($cfg['driver'] ?? 'mysql') : 'mysql';
        $driver = strtolower($driver);

        // SQLite OK; MySQL/MariaDB unreliable with DDL transactions
        return $driver === 'sqlite';
    }
}
