<?php
declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * Front Controller (Single Entry Point)
 * -------------------------------------------------------------------------
 *
 * Purpose (in simple terms):
 * Every web request comes through this file.
 * It prepares the application, captures the incoming request, runs it through
 * the framework (middleware -> routing -> controller/handler), and sends the
 * final response back to the browser.
 *
 * This is similar to Laravel's "public/index.php".
 */

// Define the project root path so the framework can locate files consistently.
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

// Load Composer autoloader (PSR-4 class loading).
require BASE_PATH . '/vendor/autoload.php';

use App\Exceptions\ErrorBootstrapper;
use App\Exceptions\Handler;
use App\Foundation\Application;
use App\Http\Kernel;
use App\Http\Request;
use App\Http\Response;

// Convert PHP warnings/notices/errors into exceptions as early as possible.
// This ensures errors are handled consistently by our Exception Handler.
ErrorBootstrapper::bootstrap();

/** @var Application $app */
$app = require BASE_PATH . '/bootstrap/app.php';

/** @var Kernel $kernel */
$kernel = $app->make('kernel');

/** @var Handler $exceptions */
$exceptions = $app->make('exceptions');

// Capture the incoming HTTP request (method, path, headers, input, etc.)
$request = Request::capture();

try {
    // Run request through the framework pipeline and produce a Response object.
    $response = $kernel->handle($request);
} catch (Throwable $e) {
    // If something fails, render a safe error response.
    // In "local" mode this may include debug details; in production it must not.
    $response = $exceptions->render($request, $e);
}

// Final step: send headers + body to the browser.
if (!$response instanceof Response) {
    // Defensive fallback: if something unexpected occurs, return a safe 500.
    $response = Response::html('500 Server Error', 500);
}

$response->send();
