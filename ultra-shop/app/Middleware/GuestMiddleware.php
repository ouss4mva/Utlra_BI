<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Pages réservées aux visiteurs (/login, /register) : un client connecté est envoyé vers /account.
 */
final class GuestMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return $request->wantsJson()
                ? Response::jsonError('Already authenticated', 409)
                : Response::redirect('/account', 302);
        }
        return $next($request);
    }
}
