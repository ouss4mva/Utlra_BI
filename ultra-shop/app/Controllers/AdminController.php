<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;

/**
 * Espace d'administration (derrière AuthMiddleware et AdminMiddleware).
 */
final class AdminController extends Controller
{
    /** GET /admin/ping : vérifie l'accès admin */
    public function ping(): Response
    {
        return Response::text('ok');
    }
}
