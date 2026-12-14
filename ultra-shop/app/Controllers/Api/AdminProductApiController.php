<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\AdminCatalogService;

/**
 * Produits, variantes et stock (admin). Rien n'est supprimé : on désactive.
 */
final class AdminProductApiController extends Controller
{
    /** GET /api/v1/admin/products?collection=&category=&active=1|0&q=&page= */
    public function index(): Response
    {
        $result = (new AdminCatalogService())->list((array) $this->request->query());
        return $this->json($result['items'], 200, $result['meta']);
    }

    /** GET /api/v1/admin/products/options : catégories feuilles, collections, genres, devises, motifs de stock */
    public function options(): Response
    {
        return $this->json((new AdminCatalogService())->options());
    }

    /** POST /api/v1/admin/products : créé inactif (aucune variante encore) */
    public function store(): Response
    {
        return $this->json((new AdminCatalogService())->create((array) $this->request->input(), (int) Auth::id()), 201);
    }

    /** GET /api/v1/admin/products/{id} */
    public function show(string $id): Response
    {
        return $this->json((new AdminCatalogService())->detail((int) $id));
    }

    /** PUT /api/v1/admin/products/{id} : champs de la liste blanche et 3 prix ; le slug ne change jamais */
    public function update(string $id): Response
    {
        return $this->json((new AdminCatalogService())->update((int) $id, (array) $this->request->input(), (int) Auth::id()));
    }

    /** POST /api/v1/admin/products/{id}/activation {"is_active": true|false} */
    public function activation(string $id): Response
    {
        return $this->json((new AdminCatalogService())->setActive((int) $id, $this->request->input('is_active'), (int) Auth::id()));
    }

    /** POST /api/v1/admin/products/{id}/variants {"sku","size","color","stock"} */
    public function addVariant(string $id): Response
    {
        return $this->json((new AdminCatalogService())->addVariant((int) $id, (array) $this->request->input(), (int) Auth::id()), 201);
    }

    /** PATCH /api/v1/admin/variants/{id} {"is_active": true|false} */
    public function updateVariant(string $id): Response
    {
        return $this->json((new AdminCatalogService())->setVariantActive((int) $id, $this->request->input('is_active'), (int) Auth::id()));
    }

    /** POST /api/v1/admin/variants/{id}/stock {"delta": -3, "reason": "damaged"} */
    public function adjustStock(string $id): Response
    {
        return $this->json((new AdminCatalogService())->adjustStock((int) $id, (array) $this->request->input(), (int) Auth::id()));
    }
}
