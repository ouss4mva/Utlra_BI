<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Réservé au rôle admin : sinon 403 (page d'erreur ou JSON selon la requête).
 * À placer après AuthMiddleware pour qu'un visiteur soit d'abord invité à se connecter.
 */
final class AdminMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::isAdmin()) {
            throw new HttpException(403, 'Forbidden');
        }
        return $next($request);
    }
}
