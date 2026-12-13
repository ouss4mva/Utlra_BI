<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Response;
use App\Services\CurrencyContext;

/**
 * Devise d'affichage : liste et choix du visiteur (gardé en session).
 */
final class CurrencyApiController extends Controller
{
    /** GET /api/v1/currencies : {"current":"EUR","currencies":[{"code":"EUR","name":"Euro"},...]} */
    public function index(): Response
    {
        $context = new CurrencyContext();
        return $this->json(['current' => $context->current(), 'currencies' => $context->available()]);
    }

    /** POST /api/v1/currency {"currency":"GBP"} (CSRF obligatoire ; 422 si devise inconnue) */
    public function update(): Response
    {
        return $this->json(['current' => (new CurrencyContext())->choose($this->request->input('currency'))]);
    }
}
