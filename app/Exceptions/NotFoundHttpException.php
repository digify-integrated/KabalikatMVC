<?php
declare(strict_types=1);

namespace App\Exceptions;

/**
 * -------------------------------------------------------------------------
 * NotFoundHttpException (404)
 * -------------------------------------------------------------------------
 *
 * Used when no route matches the requested URL.
 */
final class NotFoundHttpException extends HttpException
{
    public function __construct(string $message = 'Not Found')
    {
        parent::__construct(404, $message);
    }
}
