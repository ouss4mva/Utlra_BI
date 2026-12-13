<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Paiements (table payments) : un paiement par commande. Aucune donnée de carte n'est jamais enregistrée.
 */
final class Payment extends Model
{
    public const METHODS = ['card', 'paypal', 'bank_transfer', 'cash_on_delivery'];

    public function create(int $orderId, string $method, int $amountCents): int
    {
        $this->execute(
            "INSERT INTO payments (order_id, method, status, amount) VALUES (:order_id, :method, 'pending', :amount)",
            ['order_id' => $orderId, 'method' => $method, 'amount' => Money::fromCents($amountCents)]
        );
        return $this->db->lastInsertId();
    }

    /**
     * Changement de statut seulement depuis $from (UPDATE conditionnel : un double traitement est sans effet).
     * $setPaidAt : paid_at = NOW() (passage à 'paid'). Renvoie true si la ligne a changé.
     */
    public function updateIfStatus(int $orderId, string $from, string $to, bool $setPaidAt = false): bool
    {
        $sql = $setPaidAt
            ? 'UPDATE payments SET status = :to, paid_at = NOW() WHERE order_id = :id AND status = :from'
            : 'UPDATE payments SET status = :to WHERE order_id = :id AND status = :from';
        return $this->execute($sql, ['to' => $to, 'id' => $orderId, 'from' => $from]) === 1;
    }
}
