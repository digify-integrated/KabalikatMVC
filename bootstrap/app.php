<?php
declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * Framework Bootstrap File
 * -------------------------------------------------------------------------
 *
 * Purpose (in simple terms):
 * This file "starts" the framework. It creates the Application container,
 * loads environment settings (.env), loads configuration (config/*.php),
 * and registers core services such as:
 *   - HTTP Kernel (handles requests)
 *   - Exception Handler (renders errors safely)
 *   - Session Manager (secure sessions)
 *   - Database Manager (PDO connections)
 *   - View Factory (templates + compiled cache)
 *   - Migration Tools (CLI database migrations)
 *
 * This same bootstrap file is used by:
 *   - public/index.php (web requests)
 *   - artisan (CLI commands)
 *
 * Keeping boot logic in one place ensures consistent behavior.
 */

// BASE_PATH is the absolute path to the project root.
// public/index.php defines this for web requests.
// artisan does NOT go through public/index.php, so we define it here if missing.
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

use App\Config\Dotenv;
use App\Config\Repository;
use App\Database\DatabaseManager;
use App\Database\Migrations\MigrationCreator;
use App\Database\Migrations\MigrationRepository;
use App\Database\Migrations\Migrator;
use App\Exceptions\Handler;
use App\Foundation\Application;
use App\Http\Kernel;
use App\Session\SessionManager;
use App\View\Compiler;
use App\View\ViewFactory;

/**
 * Create the application container.
 * The container is a simple registry that stores "services"
 * (objects used across the whole framework).
 */
$app = new Application(BASE_PATH);

// We keep a global reference for helper functions that call app().
$GLOBALS['app'] = $app;

/**
 * Load environment variables from .env.
 * Example values: DB_HOST, APP_ENV, APP_KEY, etc.
 *
 * If .env is missing, Dotenv should fail gracefully (depending on your Dotenv implementation).
 */
Dotenv::load($app->basePath('.env'));

/**
 * Load configuration files from /config.
 * Each file returns an array, e.g. config/app.php, config/database.php, etc.
 */
$config = new Repository();
$config->loadFromDirectory($app->basePath('config'));

// Store config repository in the container
$app->instance('config', $config);

/**
 * Small utility to register a service under multiple keys.
 *
 * Why multiple keys?
 * - Some parts of the framework may use a simple alias like "db"
 * - Other parts may use the class name, like DatabaseManager::class
 *
 * Registering both improves ergonomics and reduces confusion for new team members.
 */
$register = static function (Application $app, string $alias, string $classKey, object $instance): void {
    $app->instance($alias, $instance);
    $app->instance($classKey, $instance);
};

/**
 * -------------------------------------------------------------------------
 * Core Services
 * -------------------------------------------------------------------------
 */

// HTTP Kernel: processes requests through middleware and routing
$kernel = new Kernel($app);
$register($app, 'kernel', Kernel::class, $kernel);

// Exception Handler: converts exceptions into safe HTTP responses
$exceptions = new Handler($app);
$register($app, 'exceptions', Handler::class, $exceptions);

// Session Manager: secure session defaults + CSRF token storage
$session = new SessionManager();
$register($app, 'session', SessionManager::class, $session);

// Database Manager: creates PDO connections using config/database.php
$dbManager = new DatabaseManager();
$register($app, 'db', DatabaseManager::class, $dbManager);

/**
 * -------------------------------------------------------------------------
 * Migration Services (CLI)
 * -------------------------------------------------------------------------
 *
 * These are used by `php artisan migrate`, rollback, etc.
 * We build them here so both CLI and web contexts have the same configuration.
 */

// Default DB connection (already configured in config/database.php + .env)
$dbConn = $dbManager->connection();

$migrationRepo = new MigrationRepository($dbConn);
$register($app, 'migrations.repo', MigrationRepository::class, $migrationRepo);

$migrator = new Migrator($dbConn, $migrationRepo, $app->basePath('database/migrations'));
$register($app, 'migrator', Migrator::class, $migrator);

$migrationCreator = new MigrationCreator($app->basePath('database/migrations'));
$register($app, 'migration.creator', MigrationCreator::class, $migrationCreator);

/**
 * -------------------------------------------------------------------------
 * View Services (Templates)
 * -------------------------------------------------------------------------
 *
 * Views live in /resources/views
 * Compiled views (cached PHP files) are written to /storage/framework/views
 *
 * The view system converts your Blade-like syntax into standard PHP for speed.
 */

$viewConfig = (array) $config->get('view', []);

$paths = $viewConfig['paths'] ?? [$app->basePath('resources/views')];
$compiledPath = (string) ($viewConfig['compiled'] ?? $app->basePath('storage/framework/views'));

// Ensure compiled view directory exists (common first-run issue on Windows/XAMPP)
if (!is_dir($compiledPath)) {
    @mkdir($compiledPath, 0775, true);
}

$viewFactory = new ViewFactory($paths, $compiledPath, new Compiler());
$register($app, 'view', ViewFactory::class, $viewFactory);

/**
 * Bootstrap complete.
 * Return the application container to whoever required this file.
 */
return $app;
