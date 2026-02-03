<?php
declare(strict_types=1);

namespace App\Exceptions;

use App\Foundation\Application;
use App\Http\Request;
use App\Http\Response;
use Throwable;

/**
 * -------------------------------------------------------------------------
 * Exception Handler
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * When something goes wrong (a "crash" / exception), this class decides:
 * 1) What to log (for developers / server records)
 * 2) What to show to the user (friendly error page vs. debug screen)
 *
 * Environment behavior:
 * - In local development with debug=true, show detailed diagnostics
 * - In production (or debug=false), show simple friendly error pages
 *
 * This avoids exposing sensitive technical details to real users.
 */
final class Handler
{
    private Application $app;
    private string $logFile;

    public function __construct(Application $app)
    {
        $this->app = $app;

        // Where we store application error logs
        $this->logFile = $app->basePath('storage/logs/app.log');
    }

    /**
     * Convert an exception into an HTTP Response the browser can understand.
     */
    public function render(Request $request, Throwable $e): Response
    {
        // App environment (local/staging/production)
        $env = (string) config('app.env', 'local');

        // Debug mode (should be false in production)
        $debug = (bool) config('app.debug', false);

        // Decide the HTTP status code (404/419/500/etc.)
        $status = $this->statusCode($e);

        // Always log server-side for later analysis
        $this->report($request, $e, $status);

        // Choose output style:
        // - debug screen for local dev
        // - friendly pages for production
        if ($debug && $env !== 'production') {
            $response = $this->renderDebug($request, $e, $status);
        } else {
            $response = $this->renderProduction($status);
        }

        // Apply any headers stored inside HttpException (e.g. 405 Allow header)
        if ($e instanceof HttpException) {
            foreach ($e->headers() as $name => $value) {
                $response->header($name, $value);
            }
        }

        // Baseline security headers
        return $response
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    /**
     * Determine the HTTP status code for this exception.
     */
    private function statusCode(Throwable $e): int
    {
        if ($e instanceof HttpException) {
            return $e->statusCode();
        }

        // Unknown errors become a generic 500 (Server Error)
        return 500;
    }

    /**
     * Write exception details to the log file (storage/logs/app.log).
     *
     * Logging is important because production users should not see debug output,
     * but developers still need a record of what happened.
     */
    private function report(Request $request, Throwable $e, int $status): void
    {
        $time = date('Y-m-d H:i:s');
        $method = $request->method();
        $path = $request->path();
        $ip = $request->ip() ?? 'unknown';

        $message = $e->getMessage();
        $class = $e::class;
        $file = $e->getFile();
        $line = $e->getLine();

        $trace = $e->getTraceAsString();

        $entry = <<<LOG
[$time] status=$status ip=$ip $method $path
$class: $message in $file:$line
trace:
$trace

LOG;

        $this->ensureLogDirectoryExists();

        // FILE_APPEND adds to the end; LOCK_EX prevents mixed output from parallel requests
        @file_put_contents($this->logFile, $entry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Ensure storage/logs exists so logging does not fail.
     */
    private function ensureLogDirectoryExists(): void
    {
        $dir = dirname($this->logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    /**
     * Render a user-friendly error page (no sensitive info).
     */
    private function renderProduction(int $status): Response
    {
        $template = $this->resolveErrorTemplate($status);

        $html = $this->renderTemplate($template, [
            'status' => $status,
        ]);

        return Response::html($html, $status);
    }

    /**
     * Render a debug error page (includes file names, stack trace, etc.).
     */
    private function renderDebug(Request $request, Throwable $e, int $status): Response
    {
        $html = $this->debugHtml($request, $e, $status);

        return Response::html($html, $status);
    }

    /**
     * Pick the best error template file:
     * - resources/views/errors/404.php (if exists)
     * - resources/views/errors/500.php (if exists)
     * - otherwise: resources/views/errors/generic.php
     */
    private function resolveErrorTemplate(int $status): string
    {
        $base = $this->app->basePath('resources/views/errors');

        $specific = $base . '/' . $status . '.php';
        if (is_file($specific)) {
            return $specific;
        }

        return $base . '/generic.php';
    }

    /**
     * Render a plain PHP template with extracted variables.
     *
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $file, array $data): string
    {
        if (!is_file($file)) {
            return $this->minimalFallbackHtml((int) ($data['status'] ?? 500));
        }

        ob_start();
        extract($data, EXTR_SKIP);
        require $file;
        return (string) ob_get_clean();
    }

    /**
     * If templates are missing, this is our "last resort" HTML.
     */
    private function minimalFallbackHtml(int $status): string
    {
        $title = match ($status) {
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            419 => 'Page Expired',
            default => 'Server Error',
        };

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . e($title) . '</title></head>'
            . '<body><h1>' . e((string) $status) . '</h1><p>' . e($title) . '</p></body></html>';
    }

    /**
     * Debug page HTML (developer-facing).
     */
    private function debugHtml(Request $request, Throwable $e, int $status): string
    {
        $title = "Exception ({$status})";

        $payload = [
            'status' => $status,
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'method' => $request->method(),
            'path' => $request->path(),
            'ip' => $request->ip(),
        ];

        if ($e instanceof HttpException) {
            $payload['headers'] = $e->headers();
        }

        $pretty = e(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
        $trace = e($e->getTraceAsString());

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$title}</title>
</head>
<body>
  <h1>{$title}</h1>
  <h2>Details</h2>
  <pre>{$pretty}</pre>
  <h2>Trace</h2>
  <pre>{$trace}</pre>
</body>
</html>
HTML;
    }
}
