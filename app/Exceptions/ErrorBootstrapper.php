<?php
declare(strict_types=1);

namespace App\Exceptions;

use ErrorException;

/**
 * -------------------------------------------------------------------------
 * ErrorBootstrapper
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * PHP has two kinds of problems:
 * 1) Exceptions (which can be caught)
 * 2) Errors (warnings/notices/fatal errors)
 *
 * This file converts most PHP errors into exceptions so our framework can handle
 * them consistently in one place (the Exception Handler).
 *
 * It also handles fatal errors at shutdown (because fatal errors cannot be caught).
 */
final class ErrorBootstrapper
{
    public static function bootstrap(): void
    {
        // Report everything; our Handler decides what to display.
        error_reporting(E_ALL);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            // Respect @ operator (suppressed errors).
            if ((error_reporting() & $severity) === 0) {
                return true;
            }

            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        register_shutdown_function(static function (): void {
            $error = error_get_last();
            if (!is_array($error)) {
                return;
            }

            $type = (int) ($error['type'] ?? 0);

            // Fatal types (cannot be caught)
            $fatalTypes = [
                E_ERROR,
                E_PARSE,
                E_CORE_ERROR,
                E_COMPILE_ERROR,
                E_USER_ERROR,
            ];

            if (!in_array($type, $fatalTypes, true)) {
                return;
            }

            // At this stage, application shutdown is already in progress.
            // We output a minimal safe response without sensitive details.
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=UTF-8');
            }

            echo '<h1>500</h1><p>Server Error</p>';
        });
    }
}
