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
    // Espace admin : visiteur -> page de connexion, client non admin -> 404 (même page que toute URL inconnue)
    $router->get('/admin{rest:(?:/.*)?}', [SpaController::class, 'admin']);
    $router->get('/{path:(?!api(?:/|$)).*}', [SpaController::class, 'show'], ['utm']);
};
