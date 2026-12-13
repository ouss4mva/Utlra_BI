<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Response;
use App\Models\Geo;

final class GeoApiController extends Controller
{
    /** GET /api/v1/countries */
    public function countries(): Response
    {
        return $this->json((new Geo())->countries());
    }

    /** GET /api/v1/countries/{iso}/cities — pays inconnu : liste vide */
    public function cities(string $iso): Response
    {
        return $this->json((new Geo())->citiesByCountryIso($iso));
    }
}
