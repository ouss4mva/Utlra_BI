<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\AdminReturnService;

/**
 * Retours (admin) : liste filtrable, transitions de la machine d'état.
 */
final class AdminReturnApiController extends Controller
{
    /** GET /api/v1/admin/returns?status=&reason=&q=&page= */
    public function index(): Response
    {
        $result = (new AdminReturnService())->list((array) $this->request->query());
        return $this->json($result['items'], 200, $result['meta']);
    }

    /** POST /api/v1/admin/returns/{id}/transition {"status":"approved"} : 409 si impossible */
    public function transition(string $id): Response
    {
        return $this->json((new AdminReturnService())->transition((int) $id, $this->request->input('status'), (int) Auth::id()));
    }
}
