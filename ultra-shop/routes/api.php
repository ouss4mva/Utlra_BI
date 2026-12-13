<?php

declare(strict_types=1);

/*
 * API JSON, toutes les routes sous /api/v1.
 * Réponses : {"ok":true,"data":...} ou {"ok":false,"error":"..."}.
 */

use App\Controllers\Api\GeoApiController;
use App\Controllers\Api\HealthApiController;
use App\Core\Router;

return static function (Router $router): void {
    $router->group(['prefix' => '/api/v1'], static function (Router $r): void {
        $r->get('/health', [HealthApiController::class, 'show']);

        $r->get('/countries', [GeoApiController::class, 'countries']);
        $r->get('/countries/{iso:[A-Za-z]{2}}/cities', [GeoApiController::class, 'cities']);
    });
};
