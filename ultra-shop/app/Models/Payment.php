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

    /** Devises acceptées par PayPal : le dirham (MAD) n'en fait pas partie. */
    public const PAYPAL_CURRENCIES = ['EUR', 'GBP', 'USD'];

    /**
     * Moyens de paiement proposés pour une commande dans cette devise.
     * Hors devises PayPal : pas de PayPal ; et si PayPal est configuré, la carte passe aussi par sa fenêtre,
     * donc elle est retirée aussi (restent virement et paiement à la livraison).
     * @return list<string>
     */
    public static function methodsFor(string $currency, bool $paypalEnabled): array
    {
        if (in_array(strtoupper($currency), self::PAYPAL_CURRENCIES, true)) {
            return self::METHODS;
        }
        $viaPayPal = $paypalEnabled ? ['card', 'paypal'] : ['paypal'];
        return array_values(array_diff(self::METHODS, $viaPayPal));
    }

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
