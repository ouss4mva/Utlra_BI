<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Response;

/**
 * API d'administration (derrière AuthMiddleware et AdminMiddleware).
 */
final class AdminApiController extends Controller
{
    /** GET /api/v1/admin/ping : vérifie l'accès admin (401 visiteur, 403 client) */
    public function ping(): Response
    {
        return $this->json(['status' => 'ok']);
    }
}
