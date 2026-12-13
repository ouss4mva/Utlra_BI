<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Exige un client connecté.
 * Page : redirection vers /login?next=<chemin demandé> ; API : 401 JSON.
 */
final class AuthMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return $next($request);
        }
        if ($request->wantsJson()) {
            return Response::jsonError('Unauthenticated', 401);
        }
        // "/" laissé lisible : /login?next=/account
        $target = str_replace('%2F', '/', rawurlencode($request->pathWithQuery()));
        return Response::redirect('/login?next=' . $target, 302);
    }
}
