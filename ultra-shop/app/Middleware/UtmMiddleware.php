<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Utm;
use Closure;

/**
 * Capture les UTM sur les GET de pages (voir Core\Utm) : première visite en cookie, dernière en session.
 */
final class UtmMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->method() === 'GET' && !$request->isApi()) {
            Utm::capture($request);
        }
        return $next($request);
    }
}
