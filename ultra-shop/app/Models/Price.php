<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Prix catalogue par produit et par devise, en centimes. Table : product_prices.
 */
final class Price extends Model
{
    /** Devises vendues : un produit actif a un prix dans chacune */
    public const CURRENCIES = ['EUR', 'GBP', 'USD', 'MAD'];

    /**
     * Prix d'un produit dans toutes ses devises.
     * @return array<string, int> devise => centimes
     */
    public function forProduct(int $productId): array
    {
        $prices = [];
        foreach ($this->fetchAll(
            'SELECT currency_code, price FROM product_prices WHERE product_id = :id ORDER BY currency_code',
            ['id' => $productId]
        ) as $r) {
            $prices[(string) $r['currency_code']] = Money::toCents((string) $r['price']);
        }
        return $prices;
    }

    /**
     * Prix de plusieurs produits dans une devise, en une requête.
     * @param list<int> $productIds
     * @return array<int, int> product_id => centimes (produit absent : pas de prix dans cette devise)
     */
    public function forProducts(array $productIds, string $currency): array
    {
        [$in, $params] = self::inList($productIds, 'p');
        if ($in === null) {
            return [];
        }
        $rows = $this->fetchAll(
            "SELECT product_id, price FROM product_prices WHERE currency_code = :currency AND product_id IN ({$in})",
            $params + ['currency' => $currency]
        );
        $prices = [];
        foreach ($rows as $r) {
            $prices[(int) $r['product_id']] = Money::toCents((string) $r['price']);
        }
        return $prices;
    }

    /** Crée ou remplace le prix d'un produit dans une devise. */
    public function set(int $productId, string $currency, int $cents): void
    {
        $this->execute(
            'INSERT INTO product_prices (product_id, currency_code, price) VALUES (:product_id, :currency, :price)
             ON DUPLICATE KEY UPDATE price = VALUES(price)',
            ['product_id' => $productId, 'currency' => $currency, 'price' => Money::fromCents($cents)]
        );
    }

    /** @param list<int> $productIds */
    public function deleteForProducts(array $productIds): int
    {
        [$in, $params] = self::inList($productIds, 'p');
        return $in === null ? 0 : $this->execute("DELETE FROM product_prices WHERE product_id IN ({$in})", $params);
    }
}
