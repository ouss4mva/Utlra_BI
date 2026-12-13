<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Avis clients. Tables : reviews, customers.
 * L'auteur n'est jamais exposé en entier : prénom et initiale du nom seulement.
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
}
