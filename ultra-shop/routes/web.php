<?php

declare(strict_types=1);

/*
 * Routes des pages HTML.
 *   $router->get('/products/{slug}', [ProductController::class, 'show']);
 *   $router->group(['prefix' => '/admin', 'middleware' => ['auth', 'role:admin']], function (Router $r): void { ... });
 */

use App\Controllers\HomeController;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);
};
