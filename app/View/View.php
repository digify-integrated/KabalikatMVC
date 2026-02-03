<?php
declare(strict_types=1);

namespace App\View;

use App\Http\Response;

/**
 * -------------------------------------------------------------------------
 * View
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * A View is simply "rendered HTML + metadata".
 *
 * Why this class exists:
 * - Sometimes you want to build HTML and then add status codes or headers
 *   before sending it to the browser.
 *
 * Example usage:
 *   return view_object('home', ['name' => 'Lawrence'])
 *       ->withHeader('X-Frame-Options', 'DENY')
 *       ->toResponse();
 */
final class View
{
    private string $contents;
    private int $status;

    /**
     * @var array<string, string>
     */
    private array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(string $contents, int $status = 200, array $headers = [])
    {
        $this->contents = $contents;
        $this->status = $status;
        $this->headers = $headers;
    }

    /**
     * Add/overwrite a header for this view.
     */
    public function withHeader(string $name, string $value): self
    {
        $name = str_replace(["\r", "\n"], '', trim($name));
        $value = str_replace(["\r", "\n"], '', trim($value));

        if ($name !== '') {
            $this->headers[$name] = $value;
        }

        return $this;
    }

    /**
     * Convert the view into a proper HTTP Response.
     */
    public function toResponse(): Response
    {
        $response = Response::html($this->contents, $this->status);

        foreach ($this->headers as $k => $v) {
            $response->header($k, $v);
        }

        return $response;
    }

    /**
     * Allow echoing the view directly.
     */
    public function __toString(): string
    {
        return $this->contents;
    }
}
