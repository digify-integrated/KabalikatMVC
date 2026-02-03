<?php
declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Connection;

/**
 * -------------------------------------------------------------------------
 * Migration Contract
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * A migration is a "database change script".
 * It helps you version-control your database structure over time.
 *
 * Example:
 * - Create users table
 * - Add a new column
 * - Create indexes
 *
 * Each migration has:
 * - up()   : apply the change
 * - down() : undo the change (rollback)
 */
interface Migration
{
    /**
     * Apply the migration.
     */
    public function up(Connection $db): void;

    /**
     * Reverse the migration.
     */
    public function down(Connection $db): void;
}
