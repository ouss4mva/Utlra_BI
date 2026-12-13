<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Response;
use App\Services\CartService;

/**
 * Panier (visiteurs compris). Chaque appel renvoie le récapitulatif complet (CartService::summary).
 * Erreurs : 422 avec "fields" (quantité, variante, code), 404 (ligne absente), 429 (trop de codes essayés),
 * 419 sans jeton CSRF (POST, PUT, DELETE).
 */
final class CartApiController extends Controller
{
    /** GET /api/v1/cart */
    public function show(): Response
    {
        return $this->json((new CartService())->summary());
    }

    /** POST /api/v1/cart/items {"variant_id":12,"quantity":1} (quantité absente = 1 ; null est refusé) */
    public function add(): Response
    {
        $input = (array) $this->request->input();
        $cart = new CartService();
        $cart->add($input['variant_id'] ?? null, array_key_exists('quantity', $input) ? $input['quantity'] : 1);
        return $this->json($cart->summary());
    }

    /** PUT /api/v1/cart/items/{variantId} {"quantity":3} (0 = retirer) */
    public function update(string $variantId): Response
    {
        $cart = new CartService();
        $cart->update($variantId, $this->request->input('quantity'));
        return $this->json($cart->summary());
    }

    /** DELETE /api/v1/cart/items/{variantId} */
    public function remove(string $variantId): Response
    {
        $cart = new CartService();
        $cart->remove($variantId);
        return $this->json($cart->summary());
    }

    /** DELETE /api/v1/cart */
    public function clear(): Response
    {
        $cart = new CartService();
        $cart->clear();
        return $this->json($cart->summary());
    }

    /** POST /api/v1/cart/coupon {"code":"WELCOME10"} */
    public function applyCoupon(): Response
    {
        $cart = new CartService();
        $cart->applyCoupon($this->request->input('code'));
        return $this->json($cart->summary());
    }

    /** DELETE /api/v1/cart/coupon */
    public function removeCoupon(): Response
    {
        $cart = new CartService();
        $cart->removeCoupon();
        return $this->json($cart->summary());
    }
}
