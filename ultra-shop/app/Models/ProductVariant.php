<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Variantes vendables (taille + coloris + stock). Tables : product_variants, products, product_prices.
 * stock_qty est renvoyé aux Services uniquement : il ne doit jamais sortir tel quel vers une page ou l'API.
 */
final class ProductVariant extends Model
{
    /**
     * Variantes actives d'un produit.
     * @return list<array{id:int, sku:string, size:string, color:string, stock_qty:int}>
     */
    public function listByProduct(int $productId): array
    {
        $rows = $this->fetchAll(
            'SELECT variant_id, sku, size, color, stock_qty
               FROM product_variants
              WHERE product_id = :product_id AND is_active = 1
              ORDER BY color, variant_id',
            ['product_id' => $productId]
        );
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['variant_id'],
            'sku' => (string) $r['sku'],
            'size' => (string) $r['size'],
            'color' => (string) $r['color'],
            'stock_qty' => (int) $r['stock_qty'],
        ], $rows);
    }

    /**
     * Variante active d'un produit actif, avec son prix dans $currency (panier, commande).
     * null si la variante ou le produit est inactif, ou s'il n'y a pas de prix dans cette devise.
     * @return array<string, mixed>|null voir map()
     */
    public function findActiveWithPrice(int $variantId, string $currency): ?array
    {
        $row = $this->fetchOne(
            self::SELECT_WITH_PRODUCT . '
              WHERE v.variant_id = :id AND v.is_active = 1 AND p.is_active = 1 AND pp.price IS NOT NULL',
            ['id' => $variantId, 'currency' => $currency]
        );
        return $row === null ? null : self::map($row);
    }

    /**
     * Plusieurs variantes actives (de produits actifs) en UNE requête, indexées par variant_id.
     * Une variante absente du résultat est inactive ou n'existe plus ; price vaut null
     * si le produit n'a pas de prix dans $currency.
     * @param list<int> $variantIds
     * @return array<int, array<string, mixed>> voir map()
     */
    public function findActiveByIds(array $variantIds, string $currency): array
    {
        [$in, $params] = self::inList($variantIds, 'v');
        if ($in === null) {
            return [];
        }
        $rows = $this->fetchAll(
            self::SELECT_WITH_PRODUCT . "
              WHERE v.variant_id IN ({$in}) AND v.is_active = 1 AND p.is_active = 1",
            $params + ['currency' => $currency]
        );
        $variants = [];
        foreach ($rows as $row) {
            $variant = self::map($row);
            $variants[$variant['id']] = $variant;
        }
        return $variants;
    }

    /**
     * Tailles et coloris existants (variantes actives de produits actifs), en une requête.
     * @return array{sizes:list<string>, colors:list<string>}
     */
    public function facets(): array
    {
        $rows = $this->fetchAll(
            'SELECT DISTINCT v.size, v.color
               FROM product_variants v
               JOIN products p ON p.product_id = v.product_id
              WHERE v.is_active = 1 AND p.is_active = 1'
        );
        $sizes = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['size'], $rows)));
        $colors = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['color'], $rows)));
        sort($colors, SORT_NATURAL | SORT_FLAG_CASE);
        return ['sizes' => $sizes, 'colors' => $colors];
    }

    /**
     * Verrouille les variantes (SELECT ... FOR UPDATE) dans l'ordre croissant de variant_id, pour que deux
     * commandes simultanées prennent leurs verrous dans le même ordre (pas de verrou mortel).
     * Seule la table product_variants est verrouillée. À appeler dans une transaction.
     * @param list<int> $variantIds
     * @return array<int, array{id:int, product_id:int, stock_qty:int, is_active:bool}> indexé par variant_id
     */
    public function lockForUpdate(array $variantIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $variantIds)));
        sort($ids);
        [$in, $params] = self::inList($ids, 'v');
        if ($in === null) {
            return [];
        }
        $rows = $this->fetchAll(
            "SELECT variant_id, product_id, stock_qty, is_active
               FROM product_variants
              WHERE variant_id IN ({$in})
              ORDER BY variant_id
                FOR UPDATE",
            $params
        );
        $locked = [];
        foreach ($rows as $r) {
            $locked[(int) $r['variant_id']] = [
                'id' => (int) $r['variant_id'],
                'product_id' => (int) $r['product_id'],
                'stock_qty' => (int) $r['stock_qty'],
                'is_active' => (int) $r['is_active'] === 1,
            ];
        }
        return $locked;
    }

    /** Retire du stock seulement s'il en reste assez : true si la ligne a changé. */
    public function decrementStock(int $variantId, int $quantity): bool
    {
        return $this->execute(
            'UPDATE product_variants SET stock_qty = stock_qty - :qty WHERE variant_id = :id AND stock_qty >= :min',
            ['qty' => $quantity, 'id' => $variantId, 'min' => $quantity]
        ) === 1;
    }

    /** Remet du stock (commande annulée). */
    public function incrementStock(int $variantId, int $quantity): bool
    {
        return $this->execute(
            'UPDATE product_variants SET stock_qty = stock_qty + :qty WHERE variant_id = :id',
            ['qty' => $quantity, 'id' => $variantId]
        ) === 1;
    }

    /**
     * Libellés "Nom (Coloris, Taille)" de variantes, actives ou non (messages d'erreur).
     * @param list<int> $variantIds
     * @return array<int, string>
     */
    public function labels(array $variantIds): array
    {
        [$in, $params] = self::inList($variantIds, 'v');
        if ($in === null) {
            return [];
        }
        $labels = [];
        foreach ($this->fetchAll(
            "SELECT v.variant_id, p.name, v.color, v.size
               FROM product_variants v JOIN products p ON p.product_id = v.product_id
              WHERE v.variant_id IN ({$in})",
            $params
        ) as $r) {
            $labels[(int) $r['variant_id']] = "{$r['name']} ({$r['color']}, {$r['size']})";
        }
        return $labels;
    }

    public function create(int $productId, string $sku, string $size, string $color, int $stock, bool $active = true): int
    {
        $this->execute(
            'INSERT INTO product_variants (product_id, sku, size, color, stock_qty, is_active)
             VALUES (:product_id, :sku, :size, :color, :stock, :active)',
            ['product_id' => $productId, 'sku' => $sku, 'size' => $size, 'color' => $color, 'stock' => $stock, 'active' => $active ? 1 : 0]
        );
        return $this->db->lastInsertId();
    }

    /** @param list<int> $productIds */
    public function deleteForProducts(array $productIds): int
    {
        [$in, $params] = self::inList($productIds, 'p');
        return $in === null ? 0 : $this->execute("DELETE FROM product_variants WHERE product_id IN ({$in})", $params);
    }

    private const SELECT_WITH_PRODUCT = '
        SELECT v.variant_id, v.product_id, v.sku, v.size, v.color, v.stock_qty,
               p.name, p.slug, p.image_url, p.unit_cost_eur, pp.price
          FROM product_variants v
          JOIN products p ON p.product_id = v.product_id
          LEFT JOIN product_prices pp ON pp.product_id = p.product_id AND pp.currency_code = :currency';

    /**
     * @return array{id:int, product_id:int, sku:string, size:string, color:string, stock_qty:int,
     *               name:string, slug:string, image_url:?string, unit_cost_eur:int, price:?int}
     *         montants en centimes (unit_cost_eur en EUR, price dans la devise demandée)
     */
    private static function map(array $r): array
    {
        return [
            'id' => (int) $r['variant_id'],
            'product_id' => (int) $r['product_id'],
            'sku' => (string) $r['sku'],
            'size' => (string) $r['size'],
            'color' => (string) $r['color'],
            'stock_qty' => (int) $r['stock_qty'],
            'name' => (string) $r['name'],
            'slug' => (string) $r['slug'],
            'image_url' => $r['image_url'] === null || $r['image_url'] === '' ? null : (string) $r['image_url'],
            'unit_cost_eur' => Money::toCents((string) $r['unit_cost_eur']),
            'price' => $r['price'] === null ? null : Money::toCents((string) $r['price']),
        ];
    }
}
