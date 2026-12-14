<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Services\CouponAdminService;

/**
 * Codes promo (admin) : jamais supprimés ; times_used n'est jamais modifiable.
 */
final class AdminCouponApiController extends Controller
{
    /** GET /api/v1/admin/coupons?active=1|0 */
    public function index(): Response
    {
        return $this->json((new CouponAdminService())->list((array) $this->request->query(), date('Y-m-d')));
    }

    /** POST /api/v1/admin/coupons */
    public function store(): Response
    {
        return $this->json((new CouponAdminService())->create((array) $this->request->input(), (int) Auth::id(), date('Y-m-d')), 201);
    }

    /** PUT /api/v1/admin/coupons/{id} */
    public function update(string $id): Response
    {
        return $this->json((new CouponAdminService())->update((int) $id, (array) $this->request->input(), (int) Auth::id(), date('Y-m-d')));
    }

    /** POST /api/v1/admin/coupons/{id}/activation {"is_active": true|false} */
    public function activation(string $id): Response
    {
        return $this->json((new CouponAdminService())->setActive((int) $id, $this->request->input('is_active'), (int) Auth::id(), date('Y-m-d')));
    }
}
