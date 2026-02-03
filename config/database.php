<?php
declare(strict_types=1);

return [
    /**
     * Default Connection
     * Determines which connection name is used unless explicitly specified.
     *
     * Example:
     *   DB_CONNECTION=mysql
     */
    'default' => env('DB_CONNECTION', 'mysql'),

    /**
     * Database Connections
     *
     * This framework supports:
     * - MySQL / MariaDB
     * - SQLite (simple single-file database)
     *
     * Note:
     * All queries should use prepared statements (our Connection class enforces this).
     */
    'connections' => [
        'mysql' => [
            'driver' => 'mysql',

            // Database host and port (for local XAMPP this is usually 127.0.0.1:3306)
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => (int) env('DB_PORT', 3306),

            // Database name (schema)
            'database' => env('DB_DATABASE', 'kabalikat'),

            // Credentials
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),

            // Character set (utf8mb4 recommended for full Unicode support, including emojis)
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),

            /**
             * Timezone handling (optional)
             *
             * Examples:
             * - "+00:00"
             * - "Asia/Manila"
             *
             * Notes:
             * - Named zones in MySQL may require timezone tables to be loaded.
             * - If null, MySQL uses its default timezone configuration.
             */
            'timezone' => env('DB_TIMEZONE', null),

            /**
             * Strict Mode (MySQL)
             * When true, MySQL rejects invalid or truncated data instead of silently adjusting it.
             * Recommended: true.
             */
            'strict' => (bool) env('DB_STRICT', true),

            /**
             * PDO options override (advanced)
             * Most users can leave this empty.
             */
            'options' => [
                // Example:
                // PDO::ATTR_TIMEOUT => 5,
            ],
        ],

        'sqlite' => [
            'driver' => 'sqlite',

            /**
             * SQLite database file path.
             * For local development, we store it under /database/database.sqlite
             */
            'database' => env('SQLITE_DATABASE', base_path('database/database.sqlite')),

            'options' => [
                // Example:
                // PDO::ATTR_TIMEOUT => 5,
            ],
        ],
    ],
];
