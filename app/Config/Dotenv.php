<?php
declare(strict_types=1);

namespace App\Config;

/**
 * -------------------------------------------------------------------------
 * Dotenv Loader
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * A ".env" file is a text file used to store project settings
 * (database credentials, environment mode, secret keys, etc.)
 *
 * Example:
 *   APP_ENV=local
 *   APP_DEBUG=true
 *   DB_HOST=127.0.0.1
 *   APP_KEY="base64:...."
 *
 * This loader reads the .env file and places the values into:
 *   - $_ENV
 *   - $_SERVER
 *   - putenv()  (so getenv() can also read them)
 *
 * Security design:
 * - No variable expansion (e.g. FOO=${BAR}) to avoid surprises
 * - No command execution (some dotenv implementations support this; we do NOT)
 * - Simple parsing rules only
 */
final class Dotenv
{
    /**
     * Load variables from a .env file into $_ENV/$_SERVER and putenv().
     *
     * @param string $envPath Path to ".env"
     * @param bool $override If true, overwrite already-set environment variables.
     *                       Default false (server environment wins over .env).
     */
    public static function load(string $envPath, bool $override = false): void
    {
        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            // Ignore empty lines and full-line comments
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Allow: export KEY=VALUE
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            // Must contain "="
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            $rawValue = trim(substr($line, $pos + 1)); // may be empty

            if ($key === '' || !self::isValidKey($key)) {
                continue;
            }

            // If not overriding, do not replace existing env values.
            if (!$override && self::isAlreadySet($key)) {
                continue;
            }

            // Strip inline comments ONLY when value is not quoted.
            $rawValue = self::stripInlineCommentIfUnquoted($rawValue);

            // Remove surrounding quotes and unescape common sequences.
            $value = self::unquote($rawValue);

            self::set($key, $value);
        }
    }

    /**
     * Check whether an environment key is already set.
     */
    private static function isAlreadySet(string $key): bool
    {
        if (array_key_exists($key, $_ENV)) {
            return true;
        }

        if (array_key_exists($key, $_SERVER)) {
            return true;
        }

        $v = getenv($key);
        return $v !== false;
    }

    /**
     * Validate environment variable keys.
     *
     * We allow:
     * - A-Z, a-z, 0-9, underscore
     * - and we require the key to start with a letter or underscore.
     *
     * This is strict enough to avoid weird keys, but flexible enough for common use.
     */
    private static function isValidKey(string $key): bool
    {
        return (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key);
    }

    /**
     * Remove inline comment markers (# ...) only if the value is not quoted.
     *
     * Examples:
     *   FOO=bar # comment  -> "bar"
     *   FOO="bar # ok"     -> "bar # ok" (do not strip)
     */
    private static function stripInlineCommentIfUnquoted(string $value): string
    {
        $value = ltrim($value);
        if ($value === '') {
            return '';
        }

        $first = $value[0];
        if ($first === '"' || $first === "'") {
            // Quoted values may contain #, do not strip comments.
            return $value;
        }

        $hashPos = strpos($value, '#');
        if ($hashPos === false) {
            return $value;
        }

        return rtrim(substr($value, 0, $hashPos));
    }

    /**
     * Remove matching surrounding quotes and unescape common sequences.
     */
    private static function unquote(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $first = $value[0];
        $last = $value[strlen($value) - 1];

        // Only unquote if the value starts and ends with the same quote.
        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
            $inner = substr($value, 1, -1);

            // Minimal unescape support
            if ($first === '"') {
                // Common escapes: \" \n \r \t
                $inner = str_replace(
                    ['\\"', '\\n', '\\r', '\\t'],
                    ['"', "\n", "\r", "\t"],
                    $inner
                );
            } else {
                // Single quotes: allow escaping \' only
                $inner = str_replace(["\\'"], ["'"], $inner);
            }

            return $inner;
        }

        return $value;
    }

    /**
     * Set the environment value in all supported places.
     */
    private static function set(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;

        // putenv helps libraries and built-in functions that rely on getenv().
        putenv($key . '=' . $value);
    }
}
