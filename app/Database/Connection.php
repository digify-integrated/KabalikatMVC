<?php
declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * -------------------------------------------------------------------------
 * Connection (PDO Wrapper)
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This class is a safe wrapper around PDO (PHP's database engine).
 * It provides a consistent API for running queries and ensures:
 * - Prepared statements are used (helps prevent SQL injection)
 * - Errors throw exceptions (so our framework can handle them cleanly)
 *
 * Example:
 *   $user = db()->selectOne('SELECT * FROM users WHERE id = ?', [$id]);
 */
final class Connection
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Access the underlying PDO object (advanced use only).
     */
    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * SELECT returning multiple rows (associative arrays).
     *
     * @param array<int|string, mixed> $bindings Values for placeholders (?)
     * @return array<int, array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        $stmt = $this->prepareAndExecute($sql, $bindings);

        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();

        return $rows;
    }

    /**
     * SELECT returning a single row or null if no rows exist.
     *
     * @param array<int|string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $stmt = $this->prepareAndExecute($sql, $bindings);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Execute a statement and return affected rows.
     *
     * For INSERT/UPDATE/DELETE, this returns how many rows were affected.
     *
     * @param array<int|string, mixed> $bindings
     */
    public function statement(string $sql, array $bindings = []): int
    {
        $stmt = $this->prepareAndExecute($sql, $bindings);
        return $stmt->rowCount();
    }

    /**
     * Convenience alias for UPDATE queries.
     *
     * @param array<int|string, mixed> $bindings
     */
    public function update(string $sql, array $bindings = []): int
    {
        return $this->statement($sql, $bindings);
    }

    /**
     * Convenience alias for DELETE queries.
     *
     * @param array<int|string, mixed> $bindings
     */
    public function delete(string $sql, array $bindings = []): int
    {
        return $this->statement($sql, $bindings);
    }

    /**
     * Insert and return last insert id.
     *
     * @param array<int|string, mixed> $bindings
     */
    public function insert(string $sql, array $bindings = []): string
    {
        $this->statement($sql, $bindings);
        return $this->pdo->lastInsertId();
    }

    /**
     * Run a transactional callback.
     *
     * IMPORTANT NOTE:
     * MySQL/MariaDB DDL statements (CREATE/DROP/ALTER) may auto-commit internally.
     * This method is defensive: it checks transaction state and avoids secondary
     * failures like "There is no active transaction".
     *
     * @template T
     * @param callable(self):T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $callback($this);

            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->commit();
                } catch (Throwable $e) {
                    // Defensive: ignore "no active transaction" commit failures
                    if (stripos($e->getMessage(), 'no active transaction') === false) {
                        throw $e;
                    }
                }
            }

            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (Throwable $rb) {
                    // Defensive: ignore "no active transaction" rollback failures
                    if (stripos($rb->getMessage(), 'no active transaction') === false) {
                        throw $rb;
                    }
                }
            }

            throw $e;
        }
    }

    /**
     * Query builder entrypoint.
     */
    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    /**
     * Prepare a SQL statement, bind values safely, then execute.
     *
     * @param array<int|string, mixed> $bindings
     */
    private function prepareAndExecute(string $sql, array $bindings): PDOStatement
    {
        $this->guardAgainstMultipleStatements($sql);

        $stmt = $this->pdo->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Failed to prepare statement.');
        }

        foreach ($bindings as $key => $value) {
            // Support positional (0-based array) and named (":id" or "id") bindings.
            if (is_int($key)) {
                // PDO positional placeholders are 1-indexed internally.
                $stmt->bindValue($key + 1, $value);
            } else {
                $param = str_starts_with($key, ':') ? $key : ':' . $key;
                $stmt->bindValue($param, $value);
            }
        }

        $stmt->execute();

        return $stmt;
    }

    /**
     * Defense-in-depth: block multiple SQL statements in one call.
     *
     * Why this exists:
     * - PDO prepared statements help prevent SQL injection.
     * - But accidentally allowing multiple statements in a single string
     *   increases risk if a developer concatenates unsafe SQL.
     *
     * This is a conservative guardrail (not a full SQL parser).
     */
    private function guardAgainstMultipleStatements(string $sql): void
    {
        $trimmed = trim($sql);

        // Allow exactly one trailing semicolon.
        if ($trimmed === '') {
            return;
        }

        $semiCount = substr_count($trimmed, ';');

        if ($semiCount === 0) {
            return;
        }

        if ($semiCount === 1 && str_ends_with($trimmed, ';')) {
            return;
        }

        throw new RuntimeException('Multiple SQL statements are not allowed in a single call.');
    }
}
