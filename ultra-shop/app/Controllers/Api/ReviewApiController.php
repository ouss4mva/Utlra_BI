<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\ReviewService;

/**
 * Avis du client connecté (derrière AuthMiddleware). Produit jamais reçu : 404.
 */
final class ReviewApiController extends Controller
{
    /** POST /api/v1/account/reviews {"product_id","rating","comment"} : 201 création, 200 mise à jour */
    public function store(): Response
    {
        $result = (new ReviewService())->submit((int) Auth::id(), (array) $this->request->input());
        return $this->json($result, $result['result'] === 'created' ? 201 : 200);
    }
}
