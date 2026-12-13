<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Exige un client connecté : sinon 401 JSON.
 * (Les pages React se protègent elles-mêmes avec RequireAuth, qui renvoie vers /login?next=.)
 */
final class AuthMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return Response::jsonError('Unauthenticated', 401);
        }
        return $next($request);
    }
}
