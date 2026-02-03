<?php
declare(strict_types=1);

namespace App\Database;

use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * QueryBuilder (Minimal, Safe-by-Default)
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This class helps you build database queries using PHP method calls
 * instead of manually writing SQL each time.
 *
 * Example:
 *   $users = db()->table('users')
 *       ->select(['id', 'name'])
 *       ->where('status', 'active')
 *       ->orderBy('id', 'desc')
 *       ->limit(10)
 *       ->get();
 *
 * Security note:
 * - All values are bound using prepared statements (prevents SQL injection).
 * - Table/column names are NOT values; they are identifiers.
 *   Therefore, we strictly validate identifiers to prevent injection.
 *
 * Scope:
 * - This is a lightweight builder for common CRUD operations.
 * - It intentionally avoids complex joins/subqueries for now.
 */
final class QueryBuilder
{
    private Connection $connection;

    /**
     * Table name is stored as a wrapped identifier (e.g. `users`).
     */
    private string $table;

    /**
     * Selected columns (wrapped identifiers unless "*").
     *
     * @var array<int, string>
     */
    private array $columns = ['*'];

    /**
     * WHERE clause parts and their bindings.
     *
     * We store each condition as:
     *   ['boolean' => 'AND'|'OR', 'sql' => '...', 'bindings' => [...]]
     *
     * @var array<int, array{boolean:string, sql:string, bindings:array<int, mixed>}>
     */
    private array $whereParts = [];

    /**
     * ORDER BY clauses (already validated/wrapped).
     *
     * @var array<int, string>
     */
    private array $orderBy = [];

    private ?int $limit = null;
    private ?int $offset = null;

    public function __construct(Connection $connection, string $table)
    {
        $this->connection = $connection;
        $this->table = $this->wrapIdentifier($table);
    }

    /**
     * Choose which columns to return.
     *
     * @param array<int, string>|string $columns
     */
    public function select(array|string $columns = ['*']): self
    {
        $cols = is_array($columns) ? $columns : [$columns];

        $this->columns = [];
        foreach ($cols as $col) {
            $col = (string) $col;
            $this->columns[] = $col === '*' ? '*' : $this->wrapIdentifier($col);
        }

        return $this;
    }

    /**
     * Add a WHERE condition (AND by default).
     *
     * Usage:
     *   ->where('id', 5)              // id = 5
     *   ->where('id', '>=', 10)       // id >= 10
     */
    public function where(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        return $this->addWhere('AND', $column, $operatorOrValue, $value);
    }

    /**
     * Add an OR WHERE condition.
     *
     * Usage:
     *   ->where('status', 'active')
     *   ->orWhere('status', 'pending')
     */
    public function orWhere(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        return $this->addWhere('OR', $column, $operatorOrValue, $value);
    }

    /**
     * WHERE column IS NULL
     */
    public function whereNull(string $column, string $boolean = 'AND'): self
    {
        $boolean = strtoupper(trim($boolean));
        if (!in_array($boolean, ['AND', 'OR'], true)) {
            throw new RuntimeException('Invalid boolean for whereNull.');
        }

        $this->whereParts[] = [
            'boolean' => $boolean,
            'sql' => $this->wrapIdentifier($column) . ' IS NULL',
            'bindings' => [],
        ];

        return $this;
    }

    /**
     * WHERE column IS NOT NULL
     */
    public function whereNotNull(string $column, string $boolean = 'AND'): self
    {
        $boolean = strtoupper(trim($boolean));
        if (!in_array($boolean, ['AND', 'OR'], true)) {
            throw new RuntimeException('Invalid boolean for whereNotNull.');
        }

        $this->whereParts[] = [
            'boolean' => $boolean,
            'sql' => $this->wrapIdentifier($column) . ' IS NOT NULL',
            'bindings' => [],
        ];

        return $this;
    }

    /**
     * WHERE column IN (?, ?, ...)
     *
     * @param array<int, mixed> $values
     */
    public function whereIn(string $column, array $values, string $boolean = 'AND'): self
    {
        $boolean = strtoupper(trim($boolean));
        if (!in_array($boolean, ['AND', 'OR'], true)) {
            throw new RuntimeException('Invalid boolean for whereIn.');
        }

        if ($values === []) {
            // Safer behavior: no values means nothing matches.
            // We convert to a false condition.
            $this->whereParts[] = [
                'boolean' => $boolean,
                'sql' => '1 = 0',
                'bindings' => [],
            ];
            return $this;
        }

        $placeholders = implode(', ', array_fill(0, count($values), '?'));

        $this->whereParts[] = [
            'boolean' => $boolean,
            'sql' => $this->wrapIdentifier($column) . " IN ({$placeholders})",
            'bindings' => array_values($values),
        ];

        return $this;
    }

    /**
     * Add an ORDER BY clause.
     */
    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $dir = strtoupper(trim($direction));
        if (!in_array($dir, ['ASC', 'DESC'], true)) {
            throw new RuntimeException('Invalid order direction.');
        }

        $this->orderBy[] = $this->wrapIdentifier($column) . " {$dir}";

        return $this;
    }

    /**
     * Set LIMIT.
     */
    public function limit(int $limit): self
    {
        $this->limit = max(0, $limit);
        return $this;
    }

    /**
     * Set OFFSET.
     */
    public function offset(int $offset): self
    {
        $this->offset = max(0, $offset);
        return $this;
    }

    /**
     * Fetch multiple rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get(): array
    {
        [$sql, $bindings] = $this->toSelectSql();
        return $this->connection->select($sql, $bindings);
    }

    /**
     * Fetch the first row or null.
     *
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $this->limit(1);
        [$sql, $bindings] = $this->toSelectSql();
        return $this->connection->selectOne($sql, $bindings);
    }

    /**
     * Count rows.
     */
    public function count(string $column = '*'): int
    {
        $col = $column === '*' ? '*' : $this->wrapIdentifier($column);

        $sql = 'SELECT COUNT(' . $col . ') AS aggregate FROM ' . $this->table . $this->compileWheres();
        $row = $this->connection->selectOne($sql, $this->compileWhereBindings());

        return (int) ($row['aggregate'] ?? 0);
    }

    /**
     * Simple pagination helper.
     *
     * @return array{data: array<int, array<string,mixed>>, total: int, per_page: int, current_page: int, last_page: int}
     */
    public function paginate(int $perPage = 15, int $page = 1): array
    {
        $perPage = max(1, $perPage);
        $page = max(1, $page);

        $total = $this->count();

        $lastPage = (int) max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        $this->limit($perPage)->offset(($page - 1) * $perPage);

        return [
            'data' => $this->get(),
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => $lastPage,
        ];
    }

    /**
     * Insert a row. Returns last insert id (string).
     *
     * @param array<string, mixed> $data
     */
    public function insert(array $data): string
    {
        if ($data === []) {
            throw new RuntimeException('Insert data cannot be empty.');
        }

        $cols = [];
        $placeholders = [];
        $bindings = [];

        foreach ($data as $col => $val) {
            $cols[] = $this->wrapIdentifier((string) $col);
            $placeholders[] = '?';
            $bindings[] = $val;
        }

        $sql = 'INSERT INTO ' . $this->table
            . ' (' . implode(', ', $cols) . ')'
            . ' VALUES (' . implode(', ', $placeholders) . ')';

        return $this->connection->insert($sql, $bindings);
    }

    /**
     * Update rows matched by WHERE. Returns affected rows.
     *
     * @param array<string, mixed> $data
     */
    public function update(array $data): int
    {
        if ($data === []) {
            throw new RuntimeException('Update data cannot be empty.');
        }
        if ($this->whereParts === []) {
            throw new RuntimeException('Refusing to update without where clause.');
        }

        $sets = [];
        $bindings = [];

        foreach ($data as $col => $val) {
            $sets[] = $this->wrapIdentifier((string) $col) . ' = ?';
            $bindings[] = $val;
        }

        $sql = 'UPDATE ' . $this->table
            . ' SET ' . implode(', ', $sets)
            . $this->compileWheres();

        $bindings = array_merge($bindings, $this->compileWhereBindings());

        return $this->connection->statement($sql, $bindings);
    }

    /**
     * Delete rows matched by WHERE. Returns affected rows.
     */
    public function delete(): int
    {
        if ($this->whereParts === []) {
            throw new RuntimeException('Refusing to delete without where clause.');
        }

        $sql = 'DELETE FROM ' . $this->table . $this->compileWheres();

        return $this->connection->statement($sql, $this->compileWhereBindings());
    }

    // ---------------------------------------------------------------------
    // Internal helpers
    // ---------------------------------------------------------------------

    private function addWhere(string $boolean, string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        $boolean = strtoupper(trim($boolean));
        if (!in_array($boolean, ['AND', 'OR'], true)) {
            throw new RuntimeException('Invalid boolean for where clause.');
        }

        // Support two forms:
        // - where('id', 5) => id = 5
        // - where('id', '>=', 10) => id >= 10
        $operator = '=';
        $val = $operatorOrValue;

        if ($value !== null) {
            $operator = (string) $operatorOrValue;
            $val = $value;
        }

        $operator = strtoupper(trim($operator));
        if (!in_array($operator, ['=', '!=', '<>', '>', '>=', '<', '<=', 'LIKE'], true)) {
            throw new RuntimeException("Unsupported operator: {$operator}");
        }

        $this->whereParts[] = [
            'boolean' => $boolean,
            'sql' => $this->wrapIdentifier($column) . " {$operator} ?",
            'bindings' => [$val],
        ];

        return $this;
    }

    /**
     * @return array{0:string,1:array<int,mixed>}
     */
    private function toSelectSql(): array
    {
        $sql = 'SELECT ' . implode(', ', $this->columns)
            . ' FROM ' . $this->table
            . $this->compileWheres();

        if ($this->orderBy !== []) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orderBy);
        }

        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . (int) $this->limit;
        }

        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . (int) $this->offset;
        }

        return [$sql, $this->compileWhereBindings()];
    }

    private function compileWheres(): string
    {
        if ($this->whereParts === []) {
            return '';
        }

        $sql = ' WHERE ';
        foreach ($this->whereParts as $i => $part) {
            $prefix = ($i === 0) ? '' : ' ' . $part['boolean'] . ' ';
            $sql .= $prefix . $part['sql'];
        }

        return $sql;
    }

    /**
     * Collect all WHERE bindings in correct order.
     *
     * @return array<int, mixed>
     */
    private function compileWhereBindings(): array
    {
        $bindings = [];
        foreach ($this->whereParts as $part) {
            foreach ($part['bindings'] as $b) {
                $bindings[] = $b;
            }
        }
        return $bindings;
    }

    /**
     * Wrap a SQL identifier in backticks safely.
     *
     * We ONLY allow letters, numbers, and underscores. This prevents injection.
     * Supports dotted identifiers like "users.id".
     */
    private function wrapIdentifier(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new RuntimeException('Identifier cannot be empty.');
        }

        $parts = explode('.', $name);
        $wrapped = [];

        foreach ($parts as $p) {
            $p = trim($p);

            if ($p === '*') {
                $wrapped[] = '*';
                continue;
            }

            // Strict whitelist: letters, numbers, underscore only
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $p)) {
                throw new RuntimeException("Invalid identifier: {$name}");
            }

            $wrapped[] = '`' . $p . '`';
        }

        return implode('.', $wrapped);
    }
}
