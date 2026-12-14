<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Réservé au rôle admin. Un client connecté non admin reçoit 404 : on ne révèle pas l'existence de l'espace admin.
 * À placer après AuthMiddleware, qui renvoie 401 à un visiteur.
 */
final class AdminMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::isAdmin()) {
            throw HttpException::notFound();
        }
        return $next($request);
    }
}
