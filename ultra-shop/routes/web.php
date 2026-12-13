<?php

declare(strict_types=1);

/*
 * Pages : l'interface est une application React (frontend/).
 * Toute URL GET hors /api renvoie la même coquille HTML ; React Router choisit la page.
 * Le middleware utm capture les UTM de la page d'arrivée (cookie première visite, session dernière visite).
 * Chargé après routes/api.php : les URL /api inconnues restent des 404 JSON.
 */

use App\Controllers\SpaController;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/{path:(?!api(?:/|$)).*}', [SpaController::class, 'show'], ['utm']);
};
