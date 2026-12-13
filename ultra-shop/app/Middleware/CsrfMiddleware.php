<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use Closure;

/**
 * Vérifie le jeton CSRF sur POST, PUT, PATCH et DELETE (pages et API).
 * Jeton : champ "_csrf" ou en-tête X-CSRF-Token. Échec : 419.
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    private const PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), self::PROTECTED_METHODS, true) && !Csrf::verify($request)) {
            throw new HttpException(419, 'CSRF token mismatch');
        }
        return $next($request);
    }
}
