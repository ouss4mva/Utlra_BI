<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Indicateurs du tableau de bord admin. Bornes de dates fournies par le service, en UTC ("AAAA-MM-JJ HH:MM:SS").
 * Chiffre d'affaires en EUR : SUM(total_amount * fx_rate_to_eur) des commandes non annulées, arrondi en SQL.
 */
final class AdminStats extends Model
{
    /** Nombre de commandes et chiffre d'affaires EUR (centimes) sur [from, to[ */
    public function ordersBetween(string $from, string $to): array
    {
        $r = $this->fetchOne(
            "SELECT COUNT(*) AS orders,
                    COALESCE(ROUND(SUM(CASE WHEN status <> 'cancelled' THEN total_amount * fx_rate_to_eur END), 2), 0) AS revenue_eur
               FROM orders
              WHERE order_datetime >= :from AND order_datetime < :to",
            ['from' => $from, 'to' => $to]
        );
        return ['orders' => (int) $r['orders'], 'revenue_eur' => Money::toCents(self::decimal2((string) $r['revenue_eur']))];
    }

    /** Compteurs "à traiter" en une requête. @return array{to_ship:int, pending_payments:int, returns_to_process:int} */
    public function workload(): array
    {
        $r = $this->fetchOne(
            "SELECT (SELECT COUNT(*) FROM orders WHERE status = 'paid') AS to_ship,
                    (SELECT COUNT(*) FROM orders o JOIN payments p ON p.order_id = o.order_id
                      WHERE o.status = 'pending' AND p.status = 'pending') AS pending_payments,
                    (SELECT COUNT(*) FROM returns WHERE status IN ('requested', 'approved', 'received')) AS returns_to_process"
        );
        return array_map('intval', $r);
    }

    /**
     * Variantes actives (de produits actifs ou non) dont le stock est <= $threshold, les plus basses d'abord.
     * @return array{total:int, items:list<array<string, mixed>>}
     */
    public function lowStock(int $threshold, int $limit): array
    {
        $total = (int) $this->fetchValue(
            'SELECT COUNT(*) FROM product_variants WHERE is_active = 1 AND stock_qty <= :t',
            ['t' => $threshold]
        );
        $rows = $this->fetchAll(
            'SELECT v.variant_id, v.sku, v.size, v.color, v.stock_qty, p.product_id, p.name, p.is_active AS product_active
               FROM product_variants v JOIN products p ON p.product_id = v.product_id
              WHERE v.is_active = 1 AND v.stock_qty <= :t
              ORDER BY v.stock_qty, p.name, v.variant_id
              LIMIT :limit',
            ['t' => $threshold, 'limit' => $limit]
        );
        return ['total' => $total, 'items' => array_map(static fn (array $r): array => [
            'variant_id' => (int) $r['variant_id'],
            'product_id' => (int) $r['product_id'],
            'name' => (string) $r['name'],
            'sku' => (string) $r['sku'],
            'size' => (string) $r['size'],
            'color' => (string) $r['color'],
            'stock_qty' => (int) $r['stock_qty'],
            'product_active' => (int) $r['product_active'] === 1,
        ], $rows)];
    }

    /**
     * Meilleurs produits depuis $from (commandes non annulées) : unités vendues et CA EUR net de remise.
     * @return list<array{product_id:int, name:string, units:int, revenue_eur:int}>
     */
    public function topProducts(string $from, int $limit): array
    {
        $rows = $this->fetchAll(
            "SELECT p.product_id, p.name, SUM(oi.quantity) AS units,
                    ROUND(SUM((oi.quantity * oi.unit_price - oi.discount_amount) * o.fx_rate_to_eur), 2) AS revenue_eur
               FROM order_items oi
               JOIN orders o ON o.order_id = oi.order_id
               JOIN product_variants v ON v.variant_id = oi.variant_id
               JOIN products p ON p.product_id = v.product_id
              WHERE o.status <> 'cancelled' AND o.order_datetime >= :from
              GROUP BY p.product_id, p.name
              ORDER BY units DESC, revenue_eur DESC, p.product_id
              LIMIT :limit",
            ['from' => $from, 'limit' => $limit]
        );
        return array_map(static fn (array $r): array => [
            'product_id' => (int) $r['product_id'],
            'name' => (string) $r['name'],
            'units' => (int) $r['units'],
            'revenue_eur' => Money::toCents(self::decimal2((string) $r['revenue_eur'])),
        ], $rows);
    }

    /** ROUND(x, 2) peut renvoyer "12.3456" sur certains types : on garde au plus 2 décimales (déjà arrondi en SQL). */
    private static function decimal2(string $value): string
    {
        return preg_match('/^(-?\d+)(?:\.(\d{1,2})\d*)?$/', $value, $m) ? $m[1] . (isset($m[2]) ? '.' . $m[2] : '') : '0';
    }
}
