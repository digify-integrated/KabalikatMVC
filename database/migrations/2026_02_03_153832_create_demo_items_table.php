<?php
declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrations\Migration;

return new class implements Migration
{
   public function up(Connection $db): void
    {
        $db->statement("CREATE TABLE IF NOT EXISTS demo_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(Connection $db): void
    {
        $db->statement("DROP TABLE IF EXISTS demo_items");
    }
};
