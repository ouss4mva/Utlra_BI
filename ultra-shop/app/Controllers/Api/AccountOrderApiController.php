<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Response;
use App\Services\OrderService;
use App\Services\ReturnService;

/**
 * Commandes du client connecté (derrière AuthMiddleware). Une commande d'un autre client répond 404, jamais 403.
 */
final class AccountOrderApiController extends Controller
{
    /** GET /api/v1/account/orders?status=delivered&page=2 (10 par page) */
    public function index(): Response
    {
        $result = (new OrderService())->listForCustomer(
            (int) Auth::id(),
            $this->request->query('status'),
            $this->request->query('page', 1)
        );
        return $this->json($result['items'], 200, $result['meta']);
    }

    /** GET /api/v1/account/orders/{id} */
    public function show(string $id): Response
    {
        $detail = (new OrderService())->customerDetail((int) $id, (int) Auth::id(), Clock::now(), (new ReturnService())->windowDays());
        return $detail === null ? $this->notFound('Order not found') : $this->json($detail);
    }

    /** POST /api/v1/account/orders/{id}/cancel : virement ou paiement à la livraison non réglé seulement */
    public function cancel(string $id): Response
    {
        $service = new OrderService();
        $service->cancelByCustomer((int) $id, (int) Auth::id());
        return $this->json(['cancelled' => true, 'number' => OrderService::number((int) $id)]);
    }
}
