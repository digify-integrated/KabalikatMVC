<?php
declare(strict_types=1);

return [
    /**
     * View Paths
     * Where template files are stored.
     *
     * Example:
     *   resources/views/home.php
     *   resources/views/layouts/app.php
     */
    'paths' => [
        base_path('resources/views'),
    ],

    /**
     * Compiled Views Path
     * The template engine compiles Blade-like syntax into cached PHP files here.
     *
     * This must be writable by PHP.
     *
     * Example:
     *   storage/framework/views
     */
    'compiled' => base_path('storage/framework/views'),
];
