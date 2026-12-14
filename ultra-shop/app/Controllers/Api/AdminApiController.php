<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Clock;
use App\Core\Controller;
use App\Core\Response;
use App\Services\AdminDashboardService;

/**
 * API d'administration (derrière AuthMiddleware puis AdminMiddleware : 401 visiteur, 404 client non admin).
 * Les contrôleurs admin restent fins : lecture de la requête, appel d'un service, réponse JSON.
 * L'admin connecté est passé aux services en paramètre (Auth::id()), jamais lu par eux dans la session.
 */
final class AdminApiController extends Controller
{
    /** GET /api/v1/admin/ping : vérifie l'accès admin */
    public function ping(): Response
    {
        return $this->json(['status' => 'ok']);
    }

    /** GET /api/v1/admin/stats : tableau de bord */
    public function stats(): Response
    {
        return $this->json((new AdminDashboardService())->stats(Clock::now()));
    }
}
