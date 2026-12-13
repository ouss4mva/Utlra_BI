<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Response;
use App\Models\Health;

final class HealthApiController extends Controller
{
    /** GET /api/v1/health */
    public function show(): Response
    {
        if (!(new Health())->databaseIsUp()) {
            return $this->jsonError('Database unavailable', 503);
        }
        return $this->json(['db' => 'up']);
    }
}
