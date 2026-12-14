<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\CollectionAdminService;

/**
 * Collections (admin) : création et modification ; ni suppression ni désactivation.
 */
final class AdminCollectionApiController extends Controller
{
    /** GET /api/v1/admin/collections */
    public function index(): Response
    {
        return $this->json((new CollectionAdminService())->list(date('Y-m-d')));
    }

    /** POST /api/v1/admin/collections */
    public function store(): Response
    {
        return $this->json((new CollectionAdminService())->create((array) $this->request->input(), (int) Auth::id(), date('Y-m-d')), 201);
    }

    /** PUT /api/v1/admin/collections/{id} */
    public function update(string $id): Response
    {
        return $this->json((new CollectionAdminService())->update((int) $id, (array) $this->request->input(), (int) Auth::id(), date('Y-m-d')));
    }
}
