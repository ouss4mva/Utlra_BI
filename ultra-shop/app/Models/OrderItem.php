<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Lignes de commande (table order_items) : une ligne par variante.
 * unit_price et discount_amount sont dans la devise de la commande, unit_cost_eur en EUR.
 */
final class OrderItem extends Model
{
    /**
     * Toutes les lignes en UNE requête INSERT.
     * @param list<array{variant_id:int, quantity:int, unit_price:int, discount_amount:int, unit_cost_eur:int}> $items centimes
     */
    public function createMany(int $orderId, array $items): void
    {
        if ($items === []) {
            return;
        }
        $values = [];
        $params = [];
        foreach (array_values($items) as $i => $item) {
            // Un nom de paramètre par ligne : un paramètre nommé ne peut pas être répété (requêtes préparées natives)
            $values[] = "(:o{$i}, :v{$i}, :q{$i}, :p{$i}, :d{$i}, :c{$i})";
            $params["o{$i}"] = $orderId;
            $params["v{$i}"] = $item['variant_id'];
            $params["q{$i}"] = $item['quantity'];
            $params["p{$i}"] = Money::fromCents($item['unit_price']);
            $params["d{$i}"] = Money::fromCents($item['discount_amount']);
            $params["c{$i}"] = Money::fromCents($item['unit_cost_eur']);
        }
        $this->execute(
            'INSERT INTO order_items (order_id, variant_id, quantity, unit_price, discount_amount, unit_cost_eur)
             VALUES ' . implode(', ', $values),
            $params
        );
    }

    /**
     * Lignes d'une commande avec le produit (nom, taille, coloris), triées par variant_id, en UNE requête.
     * returned_quantity / refunded_amount : retours non rejetés de la ligne (sous-requêtes sur ix_returns_item).
     * @return list<array{order_item_id:int, variant_id:int, product_id:int, name:string, slug:string, size:string,
     *                    color:string, image_url:?string, quantity:int, unit_price:int, discount_amount:int,
     *                    unit_cost_eur:int, returned_quantity:int, refunded_amount:int}>
     */
    public function listByOrder(int $orderId): array
    {
        $rows = $this->fetchAll(
            "SELECT oi.order_item_id, oi.variant_id, v.product_id, p.name, p.slug, v.size, v.color, p.image_url,
                    oi.quantity, oi.unit_price, oi.discount_amount, oi.unit_cost_eur,
                    (SELECT COALESCE(SUM(r.quantity), 0) FROM returns r
                      WHERE r.order_item_id = oi.order_item_id AND r.status <> 'rejected') AS returned_quantity,
                    (SELECT COALESCE(SUM(r.refund_amount), 0) FROM returns r
                      WHERE r.order_item_id = oi.order_item_id AND r.status <> 'rejected') AS refunded_amount
               FROM order_items oi
               JOIN product_variants v ON v.variant_id = oi.variant_id
               JOIN products p ON p.product_id = v.product_id
              WHERE oi.order_id = :id
              ORDER BY oi.variant_id",
            ['id' => $orderId]
        );
        return array_map(static fn (array $r): array => [
            'order_item_id' => (int) $r['order_item_id'],
            'variant_id' => (int) $r['variant_id'],
            'product_id' => (int) $r['product_id'],
            'name' => (string) $r['name'],
            'slug' => (string) $r['slug'],
            'size' => (string) $r['size'],
            'color' => (string) $r['color'],
            'image_url' => $r['image_url'] === null || $r['image_url'] === '' ? null : (string) $r['image_url'],
            'quantity' => (int) $r['quantity'],
            'unit_price' => Money::toCents((string) $r['unit_price']),
            'discount_amount' => Money::toCents((string) $r['discount_amount']),
            'unit_cost_eur' => Money::toCents((string) $r['unit_cost_eur']),
            'returned_quantity' => (int) $r['returned_quantity'],
            'refunded_amount' => Money::toCents((string) $r['refunded_amount']),
        ], $rows);
    }

    /** Somme des lignes enregistrées : quantity × unit_price − discount_amount, en centimes (contrôle d'invariant). */
    public function netTotalForOrder(int $orderId): int
    {
        $value = $this->fetchValue(
            'SELECT COALESCE(SUM(quantity * unit_price - discount_amount), 0) FROM order_items WHERE order_id = :id',
            ['id' => $orderId]
        );
        return Money::toCents((string) $value);
    }
}
