<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\CheckoutNonce;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Response;
use App\Core\Session;
use App\Core\Utm;
use App\Core\ValidationException;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\CouponService;
use App\Services\DeviceDetector;
use App\Services\OrderService;
use App\Services\PaymentService;

/**
 * Commandes (derrière AuthMiddleware). Une commande d'un autre client répond 404, jamais 403.
 * Réponse de création : {"order_id","number","next"} avec next = confirmation | declined | paypal.
 */
final class OrderApiController extends Controller
{
    private const PAYPAL_KEY = 'paypal_orders'; // order_id => identifiant de commande PayPal

    /** POST /api/v1/orders */
    public function store(): Response
    {
        $input = (array) $this->request->input();
        $nonce = $input['checkout_nonce'] ?? null;
        $existing = CheckoutNonce::orderFor($nonce);
        if ($existing === null) {
            throw new ValidationException(['checkout_nonce' => 'Your checkout session has expired. Please review your order and confirm again.'], 'Checkout expired');
        }
        if ($existing > 0) {
            // Double clic ou rechargement : la commande existe déjà
            return $this->json(['order_id' => $existing, 'number' => OrderService::number($existing), 'next' => 'confirmation', 'duplicate' => true]);
        }

        $payments = $this->payments();
        $simulation = $payments->parseSimulation($input['simulation_result'] ?? null);
        $order = (new CheckoutService())->placeOrder([
            'customer_id' => (int) Auth::id(),
            'items' => CartService::sessionItems(),
            'coupon_code' => CouponService::sessionCode(),
            'country' => $input['country'] ?? null,
            'city_id' => $input['city_id'] ?? null,
            'address' => $input['address'] ?? null,
            'postal_code' => $input['postal_code'] ?? null,
            'payment_method' => $input['payment_method'] ?? null,
            'expected_total' => $input['expected_total'] ?? null,
            'expected_currency' => $input['expected_currency'] ?? null,
            'utm' => Utm::last(),
            'device' => DeviceDetector::detect($this->request->userAgent()),
        ]);
        $id = $order['order_id'];
        CheckoutNonce::consume((string) $nonce, $id);

        $result = $payments->start($id, $order['payment_method'], $simulation);
        if ($result['outcome'] === 'paypal') {
            $pending = Session::get(self::PAYPAL_KEY, []);
            $pending[$id] = $result['paypal_order_id'];
            Session::set(self::PAYPAL_KEY, $pending);
            return $this->json([
                'order_id' => $id, 'number' => OrderService::number($id), 'next' => 'paypal',
                'paypal' => ['order_id' => $result['paypal_order_id'], 'currency' => $order['currency'], 'funding' => $order['payment_method']],
            ], 201);
        }
        return $this->json($this->outcome($id, $result['outcome']), 201);
    }

    /** GET /api/v1/orders/{id} */
    public function show(string $id): Response
    {
        $detail = (new OrderService())->detailForCustomer((int) $id, (int) Auth::id());
        if ($detail === null) {
            $this->notFound('Order not found');
        }
        return $this->json($detail);
    }

    /** POST /api/v1/orders/{id}/paypal/capture {"paypal_order_id":"..."} après accord dans la fenêtre PayPal. */
    public function paypalCapture(string $id): Response
    {
        $orderId = $this->ownedPayPalOrder($id);
        $sent = $this->inputString('paypal_order_id');
        $expected = Session::get(self::PAYPAL_KEY, [])[$orderId];
        if (!hash_equals($expected, $sent)) {
            throw new ValidationException(['paypal_order_id' => 'Unknown PayPal order.']);
        }
        $result = $this->payments()->capturePayPal($orderId, $expected);
        $this->forgetPayPal($orderId);
        return $this->json($this->outcome($orderId, $result['outcome']));
    }

    /** POST /api/v1/orders/{id}/paypal/cancel : fenêtre fermée ou erreur PayPal. */
    public function paypalCancel(string $id): Response
    {
        $orderId = $this->ownedPayPalOrder($id);
        $this->payments()->cancelPayPal($orderId);
        $this->forgetPayPal($orderId);
        return $this->json($this->outcome($orderId, 'declined'));
    }

    /** Commande payée ou en attente : panier et code vidés. Refusée : panier gardé, nouveau jeton. */
    private function outcome(int $orderId, string $outcome): array
    {
        $number = OrderService::number($orderId);
        if ($outcome === 'declined') {
            return [
                'order_id' => $orderId, 'number' => $number, 'next' => 'declined',
                'message' => "Payment declined, order {$number} was cancelled",
                'nonce' => CheckoutNonce::issue(),
            ];
        }
        (new CartService())->clear();
        (new CouponService())->remove();
        return ['order_id' => $orderId, 'number' => $number, 'next' => 'confirmation'];
    }

    /** Commande du client connecté en attente d'un paiement PayPal lancé dans cette session ; 404 sinon. */
    private function ownedPayPalOrder(string $id): int
    {
        $orderId = (int) $id;
        $pending = Session::get(self::PAYPAL_KEY, []);
        if (!isset($pending[$orderId]) || (new OrderService())->detailForCustomer($orderId, (int) Auth::id()) === null) {
            $this->notFound('Order not found');
        }
        return $orderId;
    }

    private function forgetPayPal(int $orderId): void
    {
        $pending = Session::get(self::PAYPAL_KEY, []);
        unset($pending[$orderId]);
        Session::set(self::PAYPAL_KEY, $pending);
    }

    private function payments(): PaymentService
    {
        return new PaymentService((bool) Config::get('demo_payments', false));
    }
}
