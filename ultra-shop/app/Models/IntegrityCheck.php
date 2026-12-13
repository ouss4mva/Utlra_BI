<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Contrôles de cohérence des commandes, retours et avis, pour l'ETL (scripts/check_integrity.php).
 * Chaque contrôle compte les lignes en violation : 0 partout = données cohérentes.
 */
final class IntegrityCheck extends Model
{
    /** libellé => requête COUNT(*) */
    private const CHECKS = [
        'Order total differs from its lines + shipping fee' => '
            SELECT COUNT(*) FROM orders o
             WHERE o.total_amount <> o.shipping_fee + (
                   SELECT COALESCE(SUM(oi.quantity * oi.unit_price - oi.discount_amount), 0)
                     FROM order_items oi WHERE oi.order_id = o.order_id)',
        "Paid, shipped or delivered order without a 'paid' payment" => "
            SELECT COUNT(*) FROM orders o
             WHERE o.status IN ('paid', 'shipped', 'delivered')
               AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.order_id AND p.status = 'paid')",
        'Shipped or delivered order without a shipment' => "
            SELECT COUNT(*) FROM orders o
             WHERE o.status IN ('shipped', 'delivered')
               AND NOT EXISTS (SELECT 1 FROM shipments s WHERE s.order_id = o.order_id)",
        'Order currency differs from the shipping country currency' => '
            SELECT COUNT(*) FROM orders o
              JOIN cities ci ON ci.city_id = o.ship_city_id
              JOIN countries co ON co.country_id = ci.country_id
             WHERE o.currency_code <> co.currency_code',
        'Order with a missing or zero fx_rate_to_eur' => '
            SELECT COUNT(*) FROM orders WHERE fx_rate_to_eur IS NULL OR fx_rate_to_eur <= 0',
        'Order line without unit_cost_eur (null or zero)' => '
            SELECT COUNT(*) FROM order_items WHERE unit_cost_eur IS NULL OR unit_cost_eur <= 0',
        // Contrôles supplémentaires
        'Order without any line' => '
            SELECT COUNT(*) FROM orders o WHERE NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.order_id)',
        'Order without a payment' => '
            SELECT COUNT(*) FROM orders o WHERE NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.order_id)',
        'Payment amount differs from the order total' => '
            SELECT COUNT(*) FROM payments p JOIN orders o ON o.order_id = p.order_id WHERE p.amount <> o.total_amount',
        // Retours et avis (prompt 6) : un retour « compte » tant qu'il n'est pas rejeté
        'Order line with more returned (non-rejected) units than ordered' => "
            SELECT COUNT(*) FROM (
                SELECT oi.order_item_id
                  FROM order_items oi
                  JOIN returns r ON r.order_item_id = oi.order_item_id AND r.status <> 'rejected'
                 GROUP BY oi.order_item_id, oi.quantity
                HAVING SUM(r.quantity) > oi.quantity) x",
        'Order line with non-rejected refunds above its net amount' => "
            SELECT COUNT(*) FROM (
                SELECT oi.order_item_id
                  FROM order_items oi
                  JOIN returns r ON r.order_item_id = oi.order_item_id AND r.status <> 'rejected'
                 GROUP BY oi.order_item_id, oi.quantity, oi.unit_price, oi.discount_amount
                HAVING SUM(r.refund_amount) > oi.quantity * oi.unit_price - oi.discount_amount) x",
        'Return on a line whose order is not delivered' => "
            SELECT COUNT(*) FROM returns r
              JOIN order_items oi ON oi.order_item_id = r.order_item_id
              JOIN orders o ON o.order_id = oi.order_id
             WHERE o.status <> 'delivered'",
        'Review by a customer who never received the product' => "
            SELECT COUNT(*) FROM reviews rv
             WHERE NOT EXISTS (
                   SELECT 1 FROM orders o
                     JOIN order_items oi ON oi.order_id = o.order_id
                     JOIN product_variants v ON v.variant_id = oi.variant_id
                    WHERE o.customer_id = rv.customer_id AND o.status = 'delivered' AND v.product_id = rv.product_id)",
    ];

    /** @return array<string, int> libellé => nombre de violations */
    public function run(): array
    {
        $result = [];
        foreach (self::CHECKS as $label => $sql) {
            $result[$label] = (int) $this->fetchValue($sql);
        }
        return $result;
    }
}
