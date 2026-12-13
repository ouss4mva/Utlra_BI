<?php

declare(strict_types=1);

/*
 * Routes des pages HTML.
 * Toutes les pages passent par :
 *   - utm  : capture des UTM sur les GET
 *   - csrf : jeton obligatoire sur POST, PUT, PATCH, DELETE (419 sinon)
 * Middlewares par route : auth (connecté), guest (non connecté), admin (rôle admin, après auth).
 */

use App\Controllers\AccountController;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\HomeController;
use App\Core\Router;

return static function (Router $router): void {
    $router->group(['middleware' => ['utm', 'csrf']], static function (Router $r): void {
        $r->get('/', [HomeController::class, 'index']);

        // Visiteurs uniquement
        $r->group(['middleware' => ['guest']], static function (Router $g): void {
            $g->get('/register', [AuthController::class, 'showRegister']);
            $g->post('/register', [AuthController::class, 'register']);
            $g->get('/login', [AuthController::class, 'showLogin']);
            $g->post('/login', [AuthController::class, 'login']);
        });

        $r->post('/logout', [AuthController::class, 'logout']);

        // Clients connectés
        $r->get('/account', [AccountController::class, 'index'], ['auth']);

        // Administration
        $r->group(['prefix' => '/admin', 'middleware' => ['auth', 'admin']], static function (Router $a): void {
            $a->get('/ping', [AdminController::class, 'ping']);
        });
    });
};
