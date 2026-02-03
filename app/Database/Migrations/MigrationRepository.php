<?php
declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Connection;
use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * MigrationRepository
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This class tracks which migrations have already run.
 *
 * It stores a list in a database table called "migrations".
 * Each time you run "php artisan migrate", we record the migration name.
 *
 * This allows:
 * - preventing the same migration from running twice
 * - rolling back the most recent batch
 */
final class MigrationRepository
{
    private Connection $db;

    private string $table = 'migrations';

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    /**
     * The name of the migrations tracking table.
     */
    public function table(): string
    {
        return $this->table;
    }

    /**
     * Create the migrations tracking table if it does not exist.
     */
    public function ensureTable(): void
    {
        // Detect driver from config (simple and predictable for MVP)
        $default = (string) config('database.default', 'mysql');
        $connections = (array) config('database.connections', []);
        $cfg = $connections[$default] ?? [];
        $dbDriver = is_array($cfg) ? strtolower((string) ($cfg['driver'] ?? 'mysql')) : 'mysql';

        if ($dbDriver === 'sqlite') {
            $sql = "CREATE TABLE IF NOT EXISTS {$this->table} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                migration VARCHAR(255) NOT NULL,
                batch INTEGER NOT NULL,
                ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )";
        } elseif ($dbDriver === 'mysql') {
            $sql = "CREATE TABLE IF NOT EXISTS {$this->table} (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL,
                batch INT NOT NULL,
                ran_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        } else {
            throw new RuntimeException("Unsupported DB driver for migrations table: {$dbDriver}");
        }

        $this->db->statement($sql);
    }

    public function getLastBatchNumber(): int
    {
        $row = $this->db->selectOne("SELECT MAX(batch) AS b FROM {$this->table}");
        if (!$row || !isset($row['b'])) {
            return 0;
        }
        return (int) $row['b'];
    }

    /**
     * @return array<int, string> migration names that have already run
     */
    public function getRanMigrations(): array
    {
        $rows = $this->db->select("SELECT migration FROM {$this->table} ORDER BY id ASC");

        $names = [];
        foreach ($rows as $r) {
            if (isset($r['migration']) && is_string($r['migration'])) {
                $names[] = $r['migration'];
            }
        }

        return $names;
    }

    public function log(string $migration, int $batch): void
    {
        $this->db->insert(
            "INSERT INTO {$this->table} (migration, batch) VALUES (?, ?)",
            [$migration, $batch]
        );
    }

    public function delete(string $migration): void
    {
        $this->db->statement(
            "DELETE FROM {$this->table} WHERE migration = ?",
            [$migration]
        );
    }

    /**
     * Get migrations for the last batch.
     *
     * @return array<int, string> migration names in reverse run order
     */
    public function getLastBatchMigrations(): array
    {
        $last = $this->getLastBatchNumber();
        if ($last <= 0) {
            return [];
        }

        $rows = $this->db->select(
            "SELECT migration FROM {$this->table} WHERE batch = ? ORDER BY id DESC",
            [$last]
        );

        $names = [];
        foreach ($rows as $r) {
            if (isset($r['migration']) && is_string($r['migration'])) {
                $names[] = $r['migration'];
            }
        }

        return $names;
    }

    /**
     * Get last N migrations (not batches), newest first.
     * Used for --step option.
     *
     * @return array<int, string>
     */
    public function getLastNMigrations(int $step): array
    {
        $step = max(0, $step);
        if ($step === 0) {
            return [];
        }

        // LIMIT is safe here because $step is cast to int.
        $rows = $this->db->select(
            "SELECT migration FROM {$this->table} ORDER BY id DESC LIMIT {$step}"
        );

        $names = [];
        foreach ($rows as $r) {
            if (isset($r['migration']) && is_string($r['migration'])) {
                $names[] = $r['migration'];
            }
        }

        return $names;
    }
}
