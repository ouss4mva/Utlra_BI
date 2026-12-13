<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\CheckoutNonce;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Response;
use App\Models\Payment;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\CouponService;
use App\Services\CurrencyContext;
use App\Services\PaymentService;

/**
 * Page de commande (derrière AuthMiddleware). Le contrôleur lit la session (panier, code promo, jeton)
 * et passe des paramètres explicites à CheckoutService.
 */
final class CheckoutApiController extends Controller
{
    /** GET /api/v1/checkout : jeton à usage unique, valeurs par défaut, moyens de paiement, estimation. */
    public function start(): Response
    {
        $user = Auth::user();
        $country = (string) $this->request->query('country', $user['country_iso'] ?? 'FR');
        $payments = new PaymentService((bool) Config::get('demo_payments', false));
        return $this->json([
            'nonce' => CheckoutNonce::issue(),
            'defaults' => ['country' => $user['country_iso'] ?? null, 'city_id' => $user['city_id'] ?? null],
            'cart_currency' => (new CurrencyContext())->current(),
            'payment' => [
                'methods' => Payment::METHODS,
                'simulation' => $payments->simulationVisible(),
                'paypal_client_id' => $payments->paypalClientId(),
            ],
            'quote' => $this->quoteFor($country),
        ]);
    }

    /** GET /api/v1/checkout/quote?country=XX : estimation dans la devise du pays de livraison. */
    public function quote(): Response
    {
        return $this->json($this->quoteFor((string) $this->request->query('country', '')));
    }

    private function quoteFor(string $country): array
    {
        return CheckoutService::present((new CheckoutService())->quote(
            CartService::sessionItems(),
            $country,
            CouponService::sessionCode(),
            date('Y-m-d')
        ));
    }
}
