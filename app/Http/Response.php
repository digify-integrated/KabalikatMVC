<?php
declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * Response
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * A Response is what your app sends back to the browser (or API client).
 *
 * Example:
 * - Status: 200 (OK) or 404 (Not Found)
 * - Headers: "Content-Type: text/html"
 * - Body: the HTML page (or JSON data)
 *
 * Cookies:
 * - Cookies are special response headers ("Set-Cookie")
 * - They allow browsers to store small pieces of data (like session IDs)
 */
final class Response
{
    private int $status;

    /**
     * Standard HTTP headers.
     * @var array<string, string>
     */
    private array $headers = [];

    /**
     * Cookies are emitted as separate Set-Cookie headers on send().
     * @var array<int, string>
     */
    private array $cookies = [];

    private string $body;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->body = $body;
        $this->status = $status;

        foreach ($headers as $k => $v) {
            $this->header((string) $k, (string) $v);
        }
    }

    public function status(int $status): self
    {
        $this->status = $status;
        return $this;
    }

    /**
     * Set/overwrite a header.
     *
     * Security:
     * - We reject CR/LF characters to prevent header injection.
     */
    public function header(string $name, string $value): self
    {
        $name = $this->sanitizeHeaderPart($name);
        $value = $this->sanitizeHeaderPart($value);

        if ($name !== '') {
            $this->headers[$name] = $value;
        }

        return $this;
    }

    public function body(string $body): self
    {
        $this->body = $body;
        return $this;
    }

    /**
     * Prevent caching (useful for auth pages and sensitive content).
     */
    public function noCache(): self
    {
        return $this
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    /**
     * Set a cookie.
     *
     * Options supported:
     * - path (string)
     * - domain (string)
     * - secure (bool)
     * - httponly (bool)
     * - samesite ('Lax'|'Strict'|'None')
     * - max_age (int seconds|null)
     *
     * Important browser rule:
     * - SameSite=None requires Secure=true, otherwise modern browsers reject it.
     */
    public function setCookie(string $name, string $value, array $options = []): self
    {
        $opts = array_merge([
            'path' => '/',
            'domain' => '',
            'secure' => false,
            'httponly' => true,
            'samesite' => 'Lax',
            'max_age' => null,
        ], $options);

        $sameSite = $this->normalizeSameSite((string) $opts['samesite']);

        // Enforce browser requirement: SameSite=None must be Secure
        if ($sameSite === 'None') {
            $opts['secure'] = true;
        }

        $cookie = rawurlencode($name) . '=' . rawurlencode($value);

        if (is_int($opts['max_age'])) {
            $cookie .= '; Max-Age=' . $opts['max_age'];
        }

        $path = (string) $opts['path'];
        if ($path !== '') {
            $cookie .= '; Path=' . $this->sanitizeCookiePart($path);
        }

        $domain = (string) $opts['domain'];
        if ($domain !== '') {
            $cookie .= '; Domain=' . $this->sanitizeCookiePart($domain);
        }

        if (!empty($opts['secure'])) {
            $cookie .= '; Secure';
        }

        if (!empty($opts['httponly'])) {
            $cookie .= '; HttpOnly';
        }

        $cookie .= '; SameSite=' . $sameSite;

        $this->cookies[] = $cookie;

        return $this;
    }

    /**
     * Delete a cookie by setting Max-Age=0.
     */
    public function deleteCookie(string $name, array $options = []): self
    {
        $options = array_merge([
            'max_age' => 0,
        ], $options);

        return $this->setCookie($name, '', $options);
    }

    public function send(): void
    {
        // If output already started, PHP may refuse to send headers.
        // In development, this helps catch accidental echo/var_dump before Response.
        if (headers_sent()) {
            // We still output body so the page is not blank.
            echo $this->body;
            return;
        }

        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }

        // Emit cookies as Set-Cookie headers
        foreach ($this->cookies as $cookieLine) {
            header('Set-Cookie: ' . $cookieLine, false);
        }

        echo $this->body;
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function json(array $data, int $status = 200): self
    {
        $json = json_encode(
            $data,
            JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
            | JSON_PRESERVE_ZERO_FRACTION
        );

        if ($json === false) {
            throw new RuntimeException('Failed to encode JSON response.');
        }

        return new self($json, $status, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, [
            'Location' => $to,
        ]);
    }

    private function sanitizeHeaderPart(string $value): string
    {
        // Prevent CRLF injection in headers
        return str_replace(["\r", "\n"], '', trim($value));
    }

    private function sanitizeCookiePart(string $value): string
    {
        // Cookies must not contain CRLF either
        return str_replace(["\r", "\n"], '', $value);
    }

    private function normalizeSameSite(string $value): string
    {
        $v = strtolower(trim($value));
        return match ($v) {
            'strict' => 'Strict',
            'none' => 'None',
            default => 'Lax',
        };
    }
}
