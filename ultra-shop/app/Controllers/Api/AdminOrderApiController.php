<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\AdminOrderService;

/**
 * Commandes (admin) : liste, détail avec les seules actions permises, exécution d'une action.
 */
final class AdminOrderApiController extends Controller
{
    /** GET /api/v1/admin/orders?status=&from=&to=&q=ULT-000123|email&page= */
    public function index(): Response
    {
        $result = (new AdminOrderService())->list((array) $this->request->query());
        return $this->json($result['items'], 200, $result['meta']);
    }

    /** GET /api/v1/admin/orders/{id} */
    public function show(string $id): Response
    {
        return $this->json((new AdminOrderService())->detail((int) $id));
    }

    /** POST /api/v1/admin/orders/{id}/action {"action":"ship","carrier":"DHL","tracking_number":"..."} : 409 si impossible */
    public function action(string $id): Response
    {
        $input = (array) $this->request->input();
        return $this->json((new AdminOrderService())->action((int) $id, $input['action'] ?? null, $input, (int) Auth::id()));
    }
}
