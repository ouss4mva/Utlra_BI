<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Contrat des middlewares (auth, rôle, CSRF... ajoutés plus tard).
 * Appeler $next($request) pour continuer, ou renvoyer directement une Response pour bloquer.
 */
interface MiddlewareInterface
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response;
}
