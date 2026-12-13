<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\Order;
use RuntimeException;

/**
 * Suite d'une commande créée : choisit le traitement du paiement.
 *  - virement, paiement à la livraison : restent 'pending' ;
 *  - card / paypal avec PayPal configuré : commande PayPal créée, le client paie dans la fenêtre PayPal,
 *    puis capturePayPal() vérifie montant, devise et référence avant d'accepter ;
 *  - card / paypal sans PayPal : PaymentSimulator (résultat choisi dans "Simulation result" si demo_payments).
 * Ne lit jamais la session.
 */
final class PaymentService
{
    public function __construct(
        private readonly bool $demo,
        private readonly Order $orders = new Order(),
        private readonly PaymentSimulator $simulator = new PaymentSimulator(),
        private readonly OrderService $orderService = new OrderService(),
        private readonly PayPalGateway $paypal = new PayPalGateway(),
    ) {
    }

    public function paypalEnabled(): bool
    {
        return $this->paypal->enabled();
    }

    public function paypalClientId(): ?string
    {
        return $this->paypal->enabled() ? $this->paypal->clientId() : null;
    }

    /** La liste "Simulation result" est-elle proposée ? (démo active et pas de vrai prestataire) */
    public function simulationVisible(): bool
    {
        return $this->demo && !$this->paypal->enabled();
    }

    /**
     * Valeur de la liste "Simulation result" ; sans liste : approuvé. À vérifier AVANT de créer la commande.
     * @throws ValidationException 422
     */
    public function parseSimulation(mixed $value): string
    {
        if (!$this->simulationVisible() || $value === null || $value === '') {
            return 'approved';
        }
        if (!is_string($value) || !in_array($value, PaymentSimulator::RESULTS, true)) {
            throw new ValidationException(['simulation_result' => 'Please choose approved or declined.']);
        }
        return $value;
    }

    /**
     * @return array{outcome:'paid'|'pending'|'declined'|'paypal', paypal_order_id?:string}
     */
    public function start(int $orderId, string $method, string $simulation): array
    {
        if (!in_array($method, PaymentSimulator::ONLINE_METHODS, true)) {
            $this->simulator->process($orderId, $method, 'approved'); // sans effet : reste pending
            return ['outcome' => 'pending'];
        }
        if ($this->paypal->enabled()) {
            $order = $this->order($orderId);
            try {
                $id = $this->paypal->createOrder(OrderService::number($orderId), $order['total'], $order['currency']);
                return ['outcome' => 'paypal', 'paypal_order_id' => $id];
            } catch (RuntimeException) {
                $this->orderService->cancelUnpaid($orderId);
                return ['outcome' => 'declined'];
            }
        }
        $status = $this->simulator->process($orderId, $method, $simulation);
        return ['outcome' => $status['order_status'] === 'paid' ? 'paid' : 'declined'];
    }

    /**
     * Capture PayPal : accepté seulement si PayPal confirme le montant, la devise et la référence exacts.
     * @return array{outcome:'paid'|'declined'}
     */
    public function capturePayPal(int $orderId, string $paypalOrderId): array
    {
        $order = $this->order($orderId);
        if ($order['status'] !== 'pending') {
            return ['outcome' => $order['status'] === 'paid' ? 'paid' : 'declined']; // déjà traitée
        }
        try {
            $capture = $this->paypal->capture($paypalOrderId);
        } catch (RuntimeException) {
            $capture = ['completed' => false];
        }
        $ok = $capture['completed']
            && ($capture['amount'] ?? null) === $order['total']
            && ($capture['currency'] ?? null) === $order['currency']
            && ($capture['reference'] ?? null) === OrderService::number($orderId);
        if ($ok) {
            $this->simulator->approve($orderId);
            return ['outcome' => 'paid'];
        }
        $this->orderService->cancelUnpaid($orderId);
        return ['outcome' => 'declined'];
    }

    /** Fenêtre PayPal fermée ou erreur côté navigateur : la commande est annulée (stock rendu). */
    public function cancelPayPal(int $orderId): void
    {
        $this->orderService->cancelUnpaid($orderId);
    }

    private function order(int $orderId): array
    {
        return $this->orders->findById($orderId) ?? throw new HttpException(404, 'Order not found');
    }
}
