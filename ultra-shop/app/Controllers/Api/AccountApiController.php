<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Response;
use App\Core\Utm;
use App\Services\AccountService;

/**
 * Espace client : vue d'ensemble, profil, mot de passe (derrière AuthMiddleware).
 * Le client vient toujours de la session (Auth::id()), jamais de l'entrée.
 */
final class AccountApiController extends Controller
{
    /** GET /api/v1/account : prénom, palier, 3 dernières commandes, retours en cours (+ devise et UTM) */
    public function show(): Response
    {
        return $this->json((new AccountService())->overview((int) Auth::id()) + [
            'currency' => Auth::currency(),
            'attribution' => ['first' => Utm::first(), 'last' => Utm::last()],
        ]);
    }

    /** PUT /api/v1/account/profile : champs hors liste blanche ignorés (role, email...) */
    public function updateProfile(): Response
    {
        $profile = (new AccountService())->updateProfile((int) Auth::id(), (array) $this->request->input());
        Auth::forgetCache(); // ville, pays et devise relus à la prochaine lecture
        return $this->json($profile);
    }

    /** PUT /api/v1/account/password : puis nouvel identifiant de session et nouveau jeton CSRF */
    public function changePassword(): Response
    {
        $id = (int) Auth::id();
        (new AccountService())->changePassword($id, (array) $this->request->input());
        Auth::login($id); // session_regenerate_id(true) + rotation du jeton CSRF
        return $this->json(['changed' => true, 'csrf_token' => Csrf::token()]);
    }
}
