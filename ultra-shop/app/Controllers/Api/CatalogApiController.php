<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\CatalogService;
use App\Services\CurrencyContext;
use App\Services\ReviewService;

/**
 * Catalogue public. ?currency=GBP choisit la devise des prix sans modifier la session
 * (devise inconnue : 422) ; sans ce paramètre, devise courante (CurrencyContext).
 */
final class CatalogApiController extends Controller
{
    /** GET /api/v1/products : {"ok":true,"data":[...],"meta":{page,per_page,total,pages,currency,filters}} */
    public function index(): Response
    {
        $currency = $this->currency();
        $result = (new CatalogService())->search((array) $this->request->query(), $currency);
        return $this->json($result['items'], 200, $result['meta'] + ['currency' => $currency, 'filters' => $result['filters']]);
    }

    /** GET /api/v1/products/{slug} ; my_review = null pour un visiteur */
    public function show(string $slug): Response
    {
        $product = (new CatalogService())->detail($slug, $this->currency());
        if ($product === null) {
            $this->notFound('Product not found');
        }
        // Client connecté : peut-il noter ce produit, et son avis actuel (formulaire pré-rempli)
        $product['my_review'] = Auth::check() ? (new ReviewService())->forCustomer((int) Auth::id(), (int) $product['id']) : null;
        return $this->json($product);
    }

    /** GET /api/v1/catalog/filters */
    public function filters(): Response
    {
        return $this->json((new CatalogService())->filters());
    }

    /** GET /api/v1/catalog/home : collection courante et ses produits en stock */
    public function home(): Response
    {
        $currency = $this->currency();
        return $this->json((new CatalogService())->home($currency, date('Y-m-d')) + ['currency' => $currency]);
    }

    private function currency(): string
    {
        return (new CurrencyContext())->resolve($this->request->query('currency'));
    }
}
