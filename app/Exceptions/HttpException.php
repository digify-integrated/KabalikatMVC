<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * -------------------------------------------------------------------------
 * HttpException
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This is a special kind of error used to represent HTTP problems, such as:
 * - 404 Not Found (page does not exist)
 * - 405 Method Not Allowed (wrong HTTP method used)
 * - 419 Page Expired (CSRF token mismatch)
 * - 500 Server Error (unexpected problem)
 *
 * Why we need headers here:
 * Some HTTP errors require extra headers. Example:
 * - 405 should include an "Allow" header listing permitted methods.
 *
 * This class stores:
 * - HTTP status code (e.g. 404)
 * - Message (human readable)
 * - Optional HTTP headers to send back with the response
 */
class HttpException extends RuntimeException
{
    private int $statusCode;

    /**
     * Optional headers for this HTTP response (e.g. Allow, Retry-After).
     *
     * @var array<string, string>
     */
    private array $headers = [];

    /**
     * @param int $statusCode HTTP status code (e.g., 404, 500)
     * @param array<string, string> $headers HTTP headers to add to the response
     */
    public function __construct(
        int $statusCode,
        string $message = '',
        array $headers = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->statusCode = $statusCode;
        $this->setHeaders($headers);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Replace headers.
     *
     * @param array<string, string> $headers
     */
    public function setHeaders(array $headers): self
    {
        $clean = [];

        foreach ($headers as $name => $value) {
            $name = trim((string) $name);
            $value = trim((string) $value);

            if ($name === '' || $value === '') {
                continue;
            }

            $clean[$name] = $value;
        }

        $this->headers = $clean;

        return $this;
    }

    /**
     * Add/overwrite a single header.
     */
    public function withHeader(string $name, string $value): self
    {
        $name = trim($name);
        $value = trim($value);

        if ($name !== '' && $value !== '') {
            $this->headers[$name] = $value;
        }

        return $this;
    }
}
