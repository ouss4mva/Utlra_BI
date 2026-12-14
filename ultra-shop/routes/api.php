<?php

declare(strict_types=1);

/*
 * API JSON, toutes les routes sous /api/v1. C'est la seule interface du frontend React.
 * Réponses : {"ok":true,"data":...} ou {"ok":false,"error":"...","fields":{...}}.
 * Toute requête POST/PUT/PATCH/DELETE exige l'en-tête X-CSRF-Token (jeton : GET /api/v1/csrf).
 * Middlewares par route : auth (401), guest (409), admin (404 pour un client non admin, après auth).
 */

use App\Controllers\Api\AccountApiController;
use App\Controllers\Api\AccountOrderApiController;
use App\Controllers\Api\AdminApiController;
use App\Controllers\Api\AdminCollectionApiController;
use App\Controllers\Api\AdminCouponApiController;
use App\Controllers\Api\AdminOrderApiController;
use App\Controllers\Api\AdminProductApiController;
use App\Controllers\Api\AdminReturnApiController;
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

        // Administration : visiteur 401, client non admin 404 (l'espace admin n'est pas révélé)
        $r->group(['prefix' => '/admin', 'middleware' => ['auth', 'admin']], static function (Router $a): void {
            $id = '{id:\d{1,9}}';
            $a->get('/ping', [AdminApiController::class, 'ping']);
            $a->get('/stats', [AdminApiController::class, 'stats']);

            $a->get('/products', [AdminProductApiController::class, 'index']);
            $a->post('/products', [AdminProductApiController::class, 'store']);
            $a->get('/products/options', [AdminProductApiController::class, 'options']);
            $a->get("/products/{$id}", [AdminProductApiController::class, 'show']);
            $a->put("/products/{$id}", [AdminProductApiController::class, 'update']);
            $a->post("/products/{$id}/activation", [AdminProductApiController::class, 'activation']);
            $a->post("/products/{$id}/variants", [AdminProductApiController::class, 'addVariant']);
            $a->patch("/variants/{$id}", [AdminProductApiController::class, 'updateVariant']);
            $a->post("/variants/{$id}/stock", [AdminProductApiController::class, 'adjustStock']);

            $a->get('/orders', [AdminOrderApiController::class, 'index']);
            $a->get("/orders/{$id}", [AdminOrderApiController::class, 'show']);
            $a->post("/orders/{$id}/action", [AdminOrderApiController::class, 'action']);

            $a->get('/returns', [AdminReturnApiController::class, 'index']);
            $a->post("/returns/{$id}/transition", [AdminReturnApiController::class, 'transition']);

            $a->get('/coupons', [AdminCouponApiController::class, 'index']);
            $a->post('/coupons', [AdminCouponApiController::class, 'store']);
            $a->put("/coupons/{$id}", [AdminCouponApiController::class, 'update']);
            $a->post("/coupons/{$id}/activation", [AdminCouponApiController::class, 'activation']);

            $a->get('/collections', [AdminCollectionApiController::class, 'index']);
            $a->post('/collections', [AdminCollectionApiController::class, 'store']);
            $a->put("/collections/{$id}", [AdminCollectionApiController::class, 'update']);
        });
    });
};
