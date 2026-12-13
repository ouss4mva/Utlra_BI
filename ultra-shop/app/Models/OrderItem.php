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
        $params = ['order_id' => $orderId];
        foreach (array_values($items) as $i => $item) {
            $values[] = "(:order_id, :v{$i}, :q{$i}, :p{$i}, :d{$i}, :c{$i})";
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
     * Lignes d'une commande avec le produit (nom, taille, coloris), triées par variant_id.
     * @return list<array{variant_id:int, product_id:int, name:string, slug:string, size:string, color:string,
     *                    image_url:?string, quantity:int, unit_price:int, discount_amount:int, unit_cost_eur:int}>
     */
    public function listByOrder(int $orderId): array
    {
        $rows = $this->fetchAll(
            'SELECT oi.variant_id, v.product_id, p.name, p.slug, v.size, v.color, p.image_url,
                    oi.quantity, oi.unit_price, oi.discount_amount, oi.unit_cost_eur
               FROM order_items oi
               JOIN product_variants v ON v.variant_id = oi.variant_id
               JOIN products p ON p.product_id = v.product_id
              WHERE oi.order_id = :id
              ORDER BY oi.variant_id',
            ['id' => $orderId]
        );
        return array_map(static fn (array $r): array => [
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
