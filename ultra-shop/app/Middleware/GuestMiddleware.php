<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Actions réservées aux visiteurs (inscription, connexion) : 409 JSON si déjà connecté.
 */
final class GuestMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return Response::jsonError('Already authenticated', 409);
        }
        return $next($request);
    }
}
