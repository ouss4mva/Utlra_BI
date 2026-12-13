<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Response;
use App\Services\AuthService;

/**
 * API d'authentification utilisée par le frontend React (règles : AuthService).
 * Les erreurs (422, 409, 401, 429) sont converties en JSON par l'ErrorHandler.
 * Après inscription ou connexion, le jeton CSRF change : il est renvoyé dans csrf_token.
 */
final class AuthApiController extends Controller
{
    /** POST /api/v1/auth/register */
    public function register(): Response
    {
        $user = (new AuthService())->register((array) $this->request->input());
        return $this->json(['user' => $user, 'csrf_token' => Csrf::token()], 201);
    }

    /** POST /api/v1/auth/login */
    public function login(): Response
    {
        $user = (new AuthService())->login(
            $this->inputString('email'),
            $this->inputString('password'),
            $this->request->ip()
        );
        return $this->json(['user' => $user, 'csrf_token' => Csrf::token()]);
    }

    /** POST /api/v1/auth/logout */
    public function logout(): Response
    {
        (new AuthService())->logout();
        return $this->json(['logged_out' => true]);
    }

    /** GET /api/v1/auth/me (derrière AuthMiddleware : 401 si non connecté) */
    public function me(): Response
    {
        return $this->json(Auth::user());
    }
}
