<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Core\Utm;

/**
 * Espace client (derrière AuthMiddleware).
 */
final class AccountApiController extends Controller
{
    /** GET /api/v1/account : profil, devise d'achat et UTM (panneau provisoire de test) */
    public function show(): Response
    {
        return $this->json([
            'user' => Auth::user(),
            'currency' => Auth::currency(),
            'attribution' => ['first' => Utm::first(), 'last' => Utm::last()],
        ]);
    }
}
