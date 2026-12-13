<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Commandes (table orders). order_datetime, created_at et updated_at sont gérés par la base :
 * aucune méthode d'écriture ne les renseigne.
 */
final class Order extends Model
{
    public const STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];

    /**
     * @param array{customer_id:int, coupon_id:?int, ship_city_id:int, currency_code:string, fx_rate_to_eur:string,
     *              device:string, utm_source:?string, utm_medium:?string, utm_campaign:?string,
     *              ship_address:string, ship_postal_code:string, shipping_fee:int, total_amount:int} $data
     *        montants en centimes, taux en texte décimal ("1.170000")
     */
    public function create(array $data): int
    {
        $this->execute(
            "INSERT INTO orders (customer_id, coupon_id, ship_city_id, currency_code, status, fx_rate_to_eur, device,
                                 utm_source, utm_medium, utm_campaign, ship_address, ship_postal_code,
                                 shipping_fee, total_amount)
             VALUES (:customer_id, :coupon_id, :ship_city_id, :currency_code, 'pending', :fx_rate_to_eur, :device,
                     :utm_source, :utm_medium, :utm_campaign, :ship_address, :ship_postal_code,
                     :shipping_fee, :total_amount)",
            [
                'customer_id' => $data['customer_id'],
                'coupon_id' => $data['coupon_id'],
                'ship_city_id' => $data['ship_city_id'],
                'currency_code' => $data['currency_code'],
                'fx_rate_to_eur' => $data['fx_rate_to_eur'],
                'device' => $data['device'],
                'utm_source' => $data['utm_source'],
                'utm_medium' => $data['utm_medium'],
                'utm_campaign' => $data['utm_campaign'],
                'ship_address' => $data['ship_address'],
                'ship_postal_code' => $data['ship_postal_code'],
                'shipping_fee' => Money::fromCents($data['shipping_fee']),
                'total_amount' => Money::fromCents($data['total_amount']),
            ]
        );
        return $this->db->lastInsertId();
    }

    /** Commande seule (services : paiement, annulation). @return array<string, mixed>|null voir map() */
    public function findById(int $orderId): ?array
    {
        $row = $this->fetchOne(self::SELECT_DETAIL . ' WHERE o.order_id = :id', ['id' => $orderId]);
        return $row === null ? null : self::map($row);
    }

    /** Commande d'un client donné : null si elle n'existe pas OU appartient à un autre client. */
    public function findByIdForCustomer(int $orderId, int $customerId): ?array
    {
        $row = $this->fetchOne(
            self::SELECT_DETAIL . ' WHERE o.order_id = :id AND o.customer_id = :customer_id',
            ['id' => $orderId, 'customer_id' => $customerId]
        );
        return $row === null ? null : self::map($row);
    }

    /** Changement de statut seulement depuis $from (UPDATE conditionnel) : true si la ligne a changé. */
    public function updateStatusIfCurrent(int $orderId, string $from, string $to): bool
    {
        return $this->execute(
            'UPDATE orders SET status = :to WHERE order_id = :id AND status = :from',
            ['to' => $to, 'id' => $orderId, 'from' => $from]
        ) === 1;
    }

    /** Commandes d'un client (script de test : nettoyage). @return list<int> */
    public function idsForCustomer(int $customerId): array
    {
        return array_map('intval', array_column(
            $this->fetchAll('SELECT order_id FROM orders WHERE customer_id = :id ORDER BY order_id', ['id' => $customerId]),
            'order_id'
        ));
    }

    /** Suppression (scripts de test seulement) : lignes et paiement partent en cascade. @param list<int> $ids */
    public function deleteByIds(array $ids): int
    {
        [$in, $params] = self::inList($ids, 'o');
        return $in === null ? 0 : $this->execute("DELETE FROM orders WHERE order_id IN ({$in})", $params);
    }

    private const SELECT_DETAIL = '
        SELECT o.order_id, o.customer_id, o.coupon_id, cp.code AS coupon_code, o.ship_city_id, ci.name AS city_name,
               co.iso_code AS country_iso, co.name AS country_name, o.currency_code, o.order_datetime, o.status,
               o.fx_rate_to_eur, o.device, o.utm_source, o.utm_medium, o.utm_campaign,
               o.ship_address, o.ship_postal_code, o.shipping_fee, o.total_amount,
               pay.method AS payment_method, pay.status AS payment_status, pay.amount AS payment_amount, pay.paid_at
          FROM orders o
          JOIN cities ci ON ci.city_id = o.ship_city_id
          JOIN countries co ON co.country_id = ci.country_id
          LEFT JOIN coupons cp ON cp.coupon_id = o.coupon_id
          LEFT JOIN payments pay ON pay.order_id = o.order_id';

    /** @return array<string, mixed> montants en centimes */
    private static function map(array $r): array
    {
        return [
            'id' => (int) $r['order_id'],
            'customer_id' => (int) $r['customer_id'],
            'coupon_id' => $r['coupon_id'] === null ? null : (int) $r['coupon_id'],
            'coupon_code' => $r['coupon_code'] === null ? null : (string) $r['coupon_code'],
            'city_id' => (int) $r['ship_city_id'],
            'city_name' => (string) $r['city_name'],
            'country_iso' => (string) $r['country_iso'],
            'country_name' => (string) $r['country_name'],
            'currency' => (string) $r['currency_code'],
            'ordered_at' => (string) $r['order_datetime'],
            'status' => (string) $r['status'],
            'fx_rate_to_eur' => (string) $r['fx_rate_to_eur'],
            'device' => (string) $r['device'],
            'utm_source' => $r['utm_source'],
            'utm_medium' => $r['utm_medium'],
            'utm_campaign' => $r['utm_campaign'],
            'address' => (string) $r['ship_address'],
            'postal_code' => (string) $r['ship_postal_code'],
            'shipping_fee' => Money::toCents((string) $r['shipping_fee']),
            'total' => Money::toCents((string) $r['total_amount']),
            'payment' => $r['payment_method'] === null ? null : [
                'method' => (string) $r['payment_method'],
                'status' => (string) $r['payment_status'],
                'amount' => Money::toCents((string) $r['payment_amount']),
                'paid_at' => $r['paid_at'] === null ? null : (string) $r['paid_at'],
            ],
        ];
    }
}
