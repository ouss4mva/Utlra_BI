<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Avis clients. Tables : reviews, customers, orders, order_items, product_variants.
 * L'auteur n'est jamais exposé en entier : prénom et initiale du nom seulement.
 * Un avis par client et par produit (clé unique) : une nouvelle soumission met à jour l'existant.
 */
final class Review extends Model
{
    /** @return array{average:?float, count:int} moyenne arrondie à 0,1 (null sans avis) */
    public function summaryForProduct(int $productId): array
    {
        $r = $this->fetchOne(
            'SELECT COUNT(*) AS n, AVG(rating) AS average FROM reviews WHERE product_id = :product_id',
            ['product_id' => $productId]
        ) ?? ['n' => 0, 'average' => null];
        return [
            'average' => $r['average'] === null ? null : round((float) $r['average'], 1),
            'count' => (int) $r['n'],
        ];
    }

    /** @return list<array{rating:int, comment:?string, created_at:string, author:string}> les plus récents d'abord */
    public function latestForProduct(int $productId, int $limit = 5): array
    {
        $rows = $this->fetchAll(
            'SELECT r.rating, r.comment, r.created_at, cu.first_name, LEFT(cu.last_name, 1) AS last_initial
               FROM reviews r
               JOIN customers cu ON cu.customer_id = r.customer_id
              WHERE r.product_id = :product_id
              ORDER BY r.created_at DESC, r.review_id DESC
              LIMIT :limit',
            ['product_id' => $productId, 'limit' => $limit]
        );
        return array_map(static fn (array $r): array => [
            'rating' => (int) $r['rating'],
            'comment' => $r['comment'] === null ? null : (string) $r['comment'],
            'created_at' => (string) $r['created_at'],
            'author' => trim($r['first_name'] . ' ' . ($r['last_initial'] !== '' ? mb_strtoupper((string) $r['last_initial']) . '.' : '')),
        ], $rows);
    }

    /**
     * Crée l'avis du client sur ce produit, ou met à jour note et commentaire de son avis existant
     * (clé unique uq_reviews_customer_product). updated_at change seul si une valeur change.
     * @return 'created'|'updated'|'unchanged'
     */
    public function upsert(int $customerId, int $productId, int $rating, ?string $comment): string
    {
        $affected = $this->execute(
            'INSERT INTO reviews (customer_id, product_id, rating, comment)
             VALUES (:customer_id, :product_id, :rating, :comment)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)',
            ['customer_id' => $customerId, 'product_id' => $productId, 'rating' => $rating, 'comment' => $comment]
        );
        // MySQL : 1 = ligne insérée, 2 = ligne existante modifiée, 0 = valeurs identiques
        return match ($affected) {
            1 => 'created',
            2 => 'updated',
            default => 'unchanged',
        };
    }

    /** @return array{id:int, product_id:int, rating:int, comment:?string, created_at:string, updated_at:string}|null */
    public function findByCustomerAndProduct(int $customerId, int $productId): ?array
    {
        return $this->findByCustomerAndProducts($customerId, [$productId])[$productId] ?? null;
    }

    /**
     * Avis d'un client sur plusieurs produits, en une requête (détail de commande).
     * @param list<int> $productIds
     * @return array<int, array{id:int, product_id:int, rating:int, comment:?string, created_at:string, updated_at:string}> par product_id
     */
    public function findByCustomerAndProducts(int $customerId, array $productIds): array
    {
        [$in, $params] = self::inList($productIds, 'p');
        if ($in === null) {
            return [];
        }
        $rows = $this->fetchAll(
            "SELECT review_id, product_id, rating, comment, created_at, updated_at
               FROM reviews WHERE customer_id = :customer_id AND product_id IN ({$in})",
            $params + ['customer_id' => $customerId]
        );
        $result = [];
        foreach ($rows as $r) {
            $result[(int) $r['product_id']] = [
                'id' => (int) $r['review_id'],
                'product_id' => (int) $r['product_id'],
                'rating' => (int) $r['rating'],
                'comment' => $r['comment'] === null ? null : (string) $r['comment'],
                'created_at' => (string) $r['created_at'],
                'updated_at' => (string) $r['updated_at'],
            ];
        }
        return $result;
    }

    /** Le client a-t-il reçu (commande delivered) au moins une variante de ce produit ? */
    public function customerReceivedProduct(int $customerId, int $productId): bool
    {
        return $this->fetchValue(
            "SELECT 1
               FROM orders o
               JOIN order_items oi ON oi.order_id = o.order_id
               JOIN product_variants v ON v.variant_id = oi.variant_id
              WHERE o.customer_id = :customer_id AND o.status = 'delivered' AND v.product_id = :product_id
              LIMIT 1",
            ['customer_id' => $customerId, 'product_id' => $productId]
        ) !== null;
    }

    /** Suppression (scripts de test seulement). */
    public function deleteByCustomer(int $customerId): int
    {
        return $this->execute('DELETE FROM reviews WHERE customer_id = :id', ['id' => $customerId]);
    }
}
