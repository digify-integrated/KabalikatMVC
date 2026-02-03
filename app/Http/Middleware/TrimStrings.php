<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Http\Middleware;
use App\Http\Request;
use App\Http\Response;
use Closure;

/**
 * -------------------------------------------------------------------------
 * TrimStrings Middleware
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * People sometimes submit forms with extra spaces:
 *   "  Lawrence  "
 *
 * This middleware removes the extra spaces from all submitted form fields.
 *
 * Technical note:
 * Request input is captured BEFORE middleware runs in our current pipeline.
 * Therefore trimming globals here may not change values already stored in Request.
 *
 * Best practice:
 * - Perform trimming during Request::capture() OR allow Request mutation.
 * We will keep this middleware for completeness and future flexibility.
 */
final class TrimStrings implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $this->trimArray($_GET);
        $this->trimArray($_POST);

        return $next($request);
    }

    /**
     * @param array<int|string, mixed> $data
     */
    private function trimArray(array &$data): void
    {
        foreach ($data as $k => $v) {
            if (is_string($v)) {
                $data[$k] = trim($v);
            } elseif (is_array($v)) {
                $this->trimArray($v);
                $data[$k] = $v;
            }
        }
    }
}
