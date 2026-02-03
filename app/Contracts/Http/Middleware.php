<?php
declare(strict_types=1);

namespace App\Contracts\Http;

use App\Http\Request;
use App\Http\Response;
use Closure;

interface Middleware
{
    public function handle(Request $request, Closure $next): Response;
}
