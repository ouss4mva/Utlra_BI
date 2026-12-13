<?php

declare(strict_types=1);

/*
 * API JSON, toutes les routes sous /api/v1. C'est la seule interface du frontend React.
 * Réponses : {"ok":true,"data":...} ou {"ok":false,"error":"...","fields":{...}}.
 * Toute requête POST/PUT/PATCH/DELETE exige l'en-tête X-CSRF-Token (jeton : GET /api/v1/csrf).
 * Middlewares par route : auth (401), guest (409), admin (403, après auth).
 */

use App\Controllers\Api\AccountApiController;
use App\Controllers\Api\AccountOrderApiController;
use App\Controllers\Api\AdminApiController;
use App\Controllers\Api\AuthApiController;
use App\Controllers\Api\CartApiController;
use App\Controllers\Api\CatalogApiController;
use App\Controllers\Api\CheckoutApiController;
use App\Controllers\Api\CsrfApiController;
use App\Controllers\Api\CurrencyApiController;
use App\Controllers\Api\GeoApiController;
use App\Controllers\Api\HealthApiController;
use App\Controllers\Api\OrderApiController;
use App\Controllers\Api\ReturnApiController;
use App\Controllers\Api\ReviewApiController;
use App\Core\Router;

return static function (Router $router): void {
    $router->group(['prefix' => '/api/v1', 'middleware' => ['csrf']], static function (Router $r): void {
        $r->get('/health', [HealthApiController::class, 'show']);
        $r->get('/csrf', [CsrfApiController::class, 'show']);

        $r->get('/countries', [GeoApiController::class, 'countries']);
        $r->get('/countries/{iso:[A-Za-z]{2}}/cities', [GeoApiController::class, 'cities']);

        // Devise d'affichage
        $r->get('/currencies', [CurrencyApiController::class, 'index']);
        $r->post('/currency', [CurrencyApiController::class, 'update']);

        // Catalogue (public)
        $r->get('/products', [CatalogApiController::class, 'index']);
        $r->get('/products/{slug:[a-z0-9-]{1,180}}', [CatalogApiController::class, 'show']);
        $r->get('/catalog/filters', [CatalogApiController::class, 'filters']);
        $r->get('/catalog/home', [CatalogApiController::class, 'home']);

        // Panier (session, visiteurs compris)
        $r->get('/cart', [CartApiController::class, 'show']);
        $r->delete('/cart', [CartApiController::class, 'clear']);
        $r->post('/cart/items', [CartApiController::class, 'add']);
        $r->put('/cart/items/{variantId:\d{1,9}}', [CartApiController::class, 'update']);
        $r->delete('/cart/items/{variantId:\d{1,9}}', [CartApiController::class, 'remove']);
        $r->post('/cart/coupon', [CartApiController::class, 'applyCoupon']);
        $r->delete('/cart/coupon', [CartApiController::class, 'removeCoupon']);

        // Commande (clients connectés)
        $r->group(['middleware' => ['auth']], static function (Router $o): void {
            $o->get('/checkout', [CheckoutApiController::class, 'start']);
            $o->get('/checkout/quote', [CheckoutApiController::class, 'quote']);
            $o->post('/orders', [OrderApiController::class, 'store']);
            $o->get('/orders/{id:\d{1,9}}', [OrderApiController::class, 'show']);
            $o->post('/orders/{id:\d{1,9}}/paypal/capture', [OrderApiController::class, 'paypalCapture']);
            $o->post('/orders/{id:\d{1,9}}/paypal/cancel', [OrderApiController::class, 'paypalCancel']);
        });

        $r->group(['prefix' => '/auth'], static function (Router $a): void {
            $a->post('/register', [AuthApiController::class, 'register'], ['guest']);
            $a->post('/login', [AuthApiController::class, 'login'], ['guest']);
            $a->post('/logout', [AuthApiController::class, 'logout']);
            $a->get('/me', [AuthApiController::class, 'me'], ['auth']);
        });

        // Espace client : toute lecture et écriture est limitée au client connecté (autre client : 404)
        $r->group(['prefix' => '/account', 'middleware' => ['auth']], static function (Router $a): void {
            $a->get('', [AccountApiController::class, 'show']);
            $a->put('/profile', [AccountApiController::class, 'updateProfile']);
            $a->put('/password', [AccountApiController::class, 'changePassword']);
            $a->get('/orders', [AccountOrderApiController::class, 'index']);
            $a->get('/orders/{id:\d{1,9}}', [AccountOrderApiController::class, 'show']);
            $a->post('/orders/{id:\d{1,9}}/cancel', [AccountOrderApiController::class, 'cancel']);
            $a->get('/returns', [ReturnApiController::class, 'index']);
            $a->post('/returns', [ReturnApiController::class, 'store']);
            $a->post('/reviews', [ReviewApiController::class, 'store']);
        });

        $r->group(['prefix' => '/admin', 'middleware' => ['auth', 'admin']], static function (Router $a): void {
            $a->get('/ping', [AdminApiController::class, 'ping']);
        });
    });
};
