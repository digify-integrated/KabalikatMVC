<?php
declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrations\Migration;

return new class implements Migration
{
    public function up(Connection $db): void
    {
        // Apply changes here.
        //
        // Example (MySQL / MariaDB):
        // $db->statement("CREATE TABLE IF NOT EXISTS users (
        //   id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        //   name VARCHAR(255) NOT NULL,
        //   created_at TIMESTAMP NULL DEFAULT NULL,
        //   updated_at TIMESTAMP NULL DEFAULT NULL
        // ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Example (SQLite):
        // $db->statement("CREATE TABLE IF NOT EXISTS users (
        //   id INTEGER PRIMARY KEY AUTOINCREMENT,
        //   name TEXT NOT NULL
        // )");
    }

    public function down(Connection $db): void
    {
        // Undo changes here.
        //
        // Example:
        // $db->statement("DROP TABLE IF EXISTS users");
    }
};
