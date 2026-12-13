<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Order;
use App\Models\Payment;
use InvalidArgumentException;

/**
 * Paiement simulé (démonstration) : aucun numéro de carte n'est demandé, transmis ni enregistré.
 * Chaque traitement est une nouvelle transaction faite d'UPDATE conditionnels (... WHERE status = 'pending') :
 * traiter deux fois la même commande est sans effet.
 *  - card / paypal approuvé : paiement 'paid' (paid_at = NOW()), commande 'paid' ;
 *  - card / paypal refusé   : OrderService::cancelUnpaid (commande 'cancelled', paiement 'failed', stock et code rendus) ;
 *  - bank_transfer / cash_on_delivery : restent 'pending'.
 */
final class PaymentSimulator
{
    public const RESULTS = ['approved', 'declined'];
    public const ONLINE_METHODS = ['card', 'paypal'];

    public function __construct(
        private readonly Order $orders = new Order(),
        private readonly Payment $payments = new Payment(),
        private readonly OrderService $orderService = new OrderService(),
        private readonly ?Database $db = null,
    ) {
    }

    /**
     * @return array{order_status:string, payment_status:string}
     * @throws InvalidArgumentException commande inconnue, moyen différent de celui de la commande, résultat inconnu
     */
    public function process(int $orderId, string $method, string $result): array
    {
        $order = $this->orders->findById($orderId);
        if ($order === null || $order['payment'] === null) {
            throw new InvalidArgumentException("Unknown order {$orderId}.");
        }
        if ($order['payment']['method'] !== $method) {
            throw new InvalidArgumentException('Payment method does not match the order.');
        }
        if (!in_array($result, self::RESULTS, true)) {
            throw new InvalidArgumentException("Unknown simulation result '{$result}'.");
        }

        if (in_array($method, self::ONLINE_METHODS, true)) {
            $result === 'approved' ? $this->approve($orderId) : $this->orderService->cancelUnpaid($orderId);
        }
        $after = $this->orders->findById($orderId);
        return ['order_status' => $after['status'], 'payment_status' => $after['payment']['status']];
    }

    /** Paiement accepté (simulé ou confirmé par PayPal) : true si la commande vient de passer à 'paid'. */
    public function approve(int $orderId): bool
    {
        return ($this->db ?? Database::instance())->transaction(function () use ($orderId): bool {
            if (!$this->orders->updateStatusIfCurrent($orderId, 'pending', 'paid')) {
                return false; // déjà payée ou annulée
            }
            return $this->payments->updateIfStatus($orderId, 'pending', 'paid', true);
        });
    }
}
