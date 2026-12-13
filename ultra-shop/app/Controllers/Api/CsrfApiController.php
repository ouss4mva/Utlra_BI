<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Response;

final class CsrfApiController extends Controller
{
    /** GET /api/v1/csrf : jeton à renvoyer dans l'en-tête X-CSRF-Token (ou le champ _csrf) */
    public function show(): Response
    {
        return $this->json(['token' => Csrf::token(), 'header' => Csrf::HEADER, 'field' => Csrf::FIELD]);
    }
}
