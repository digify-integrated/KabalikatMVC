<?php
declare(strict_types=1);

return [
    /**
     * Transactional Migrations
     *
     * - sqlite: generally OK to run migrations in transactions
     * - mysql/mariadb: DDL often auto-commits, transactions may not behave reliably
     *
     * Recommended:
     * - Leave as null to let Migrator auto-decide based on the DB driver
     * - Set true/false explicitly if you know what you are doing
     *
     * Env:
     *   MIGRATIONS_TRANSACTIONAL=true|false
     */
    'transactional' => env('MIGRATIONS_TRANSACTIONAL', null),
];
