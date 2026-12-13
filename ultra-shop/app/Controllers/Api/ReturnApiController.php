<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Response;
use App\Services\ReturnService;

/**
 * Retours du client connecté (derrière AuthMiddleware). Ligne d'un autre client : 404.
 */
final class ReturnApiController extends Controller
{
    /** GET /api/v1/account/returns?page=1 */
    public function index(): Response
    {
        $result = (new ReturnService())->listForCustomer((int) Auth::id(), $this->request->query('page', 1));
        return $this->json($result['items'], 200, $result['meta']);
    }

    /** POST /api/v1/account/returns {"order_item_id","quantity","reason"} */
    public function store(): Response
    {
        $created = (new ReturnService())->request(
            (int) Auth::id(),
            $this->request->input('order_item_id'),
            $this->request->input('quantity'),
            $this->request->input('reason'),
            Clock::now()
        );
        return $this->json($created, 201);
    }
}
