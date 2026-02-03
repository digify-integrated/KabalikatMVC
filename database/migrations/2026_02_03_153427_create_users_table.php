<?php
declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrations\Migration;

return new class implements Migration
{
    public function up(Connection $db): void
    {
        // Example (MySQL):
        // $db->statement("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL)");
    }

    public function down(Connection $db): void
    {
        // Example:
        // $db->statement("DROP TABLE IF EXISTS users");
    }
};
