<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Produits (modèles, sans taille ni coloris). Tables : products, product_prices, categories, collections.
 * Un produit n'est listé que s'il est actif ET a un prix dans la devise demandée (jointure sur product_prices).
 * Les filtres arrivent déjà nettoyés par CatalogService.
 */
final class Product extends Model
{
    /** Tris autorisés : seule une clé de cette liste choisit l'ORDER BY (jamais la valeur reçue). */
    public const SORTS = [
        'newest' => 'p.created_at DESC, p.product_id DESC',
        'price_asc' => 'pp.price ASC, p.product_id ASC',
        'price_desc' => 'pp.price DESC, p.product_id DESC',
    ];

    /**
     * Une page de produits : une seule requête, quel que soit le nombre de produits.
     *
     * Filtres (tous facultatifs) :
     *   category (slug : une famille inclut ses sous-catégories), category_id (exact), collection (id),
     *   gender, size, color (une même variante active les porte), min_price / max_price (centimes, $currency),
     *   q (texte dans le nom), in_stock (bool), exclude_id
     *
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>> voir map()
     */
    public function list(array $filters, string $sort, int $page, int $perPage, string $currency): array
    {
        [$where, $params] = $this->where($filters, $currency);
        $order = self::SORTS[$sort] ?? self::SORTS['newest'];
        $rows = $this->fetchAll(
            "SELECT p.product_id, p.name, p.slug, p.gender, p.image_url, p.collection_id, p.created_at,
                    c.name AS category_name, c.slug AS category_slug, pp.price,
                    EXISTS (SELECT 1 FROM product_variants sv
                             WHERE sv.product_id = p.product_id AND sv.is_active = 1 AND sv.stock_qty > 0) AS in_stock
               FROM products p
               JOIN product_prices pp ON pp.product_id = p.product_id AND pp.currency_code = :currency
               JOIN categories c ON c.category_id = p.category_id
               LEFT JOIN categories pc ON pc.category_id = c.parent_id
              WHERE {$where}
              ORDER BY {$order}
              LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage]
        );
        return array_map([self::class, 'map'], $rows);
    }

    /** @param array<string, mixed> $filters mêmes filtres que list() */
    public function count(array $filters, string $currency): int
    {
        [$where, $params] = $this->where($filters, $currency);
        return (int) $this->fetchValue(
            "SELECT COUNT(*)
               FROM products p
               JOIN product_prices pp ON pp.product_id = p.product_id AND pp.currency_code = :currency
               JOIN categories c ON c.category_id = p.category_id
               LEFT JOIN categories pc ON pc.category_id = c.parent_id
              WHERE {$where}",
            $params
        );
    }

    /**
     * Produit actif par son slug, avec catégorie, famille, collection et prix dans $currency
     * (price null s'il n'a pas de prix dans cette devise).
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug, string $currency): ?array
    {
        $r = $this->fetchOne(
            'SELECT p.product_id, p.name, p.slug, p.description, p.gender, p.material, p.image_url,
                    p.collection_id, p.category_id, p.created_at,
                    c.name AS category_name, c.slug AS category_slug,
                    pc.name AS family_name, pc.slug AS family_slug,
                    col.name AS collection_name, pp.price
               FROM products p
               JOIN categories c ON c.category_id = p.category_id
               LEFT JOIN categories pc ON pc.category_id = c.parent_id
               JOIN collections col ON col.collection_id = p.collection_id
               LEFT JOIN product_prices pp ON pp.product_id = p.product_id AND pp.currency_code = :currency
              WHERE p.slug = :slug AND p.is_active = 1',
            ['slug' => $slug, 'currency' => $currency]
        );
        if ($r === null) {
            return null;
        }
        return [
            'id' => (int) $r['product_id'],
            'name' => (string) $r['name'],
            'slug' => (string) $r['slug'],
            'description' => $r['description'] === null ? null : (string) $r['description'],
            'gender' => (string) $r['gender'],
            'material' => $r['material'] === null ? null : (string) $r['material'],
            'image_url' => self::nullableString($r['image_url']),
            'category_id' => (int) $r['category_id'],
            'category' => ['name' => (string) $r['category_name'], 'slug' => (string) $r['category_slug']],
            'family' => $r['family_slug'] === null ? null : ['name' => (string) $r['family_name'], 'slug' => (string) $r['family_slug']],
            'collection' => ['id' => (int) $r['collection_id'], 'name' => (string) $r['collection_name']],
            'price' => $r['price'] === null ? null : Money::toCents((string) $r['price']),
        ];
    }

    /**
     * Produits liés : même catégorie, en stock, avec un prix dans $currency, les plus récents d'abord.
     * @param array{id:int, category_id:int} $product
     * @return list<array<string, mixed>>
     */
    public function related(array $product, string $currency, int $limit = 4): array
    {
        return $this->list(
            ['category_id' => $product['category_id'], 'in_stock' => true, 'exclude_id' => $product['id']],
            'newest',
            1,
            $limit,
            $currency
        );
    }

    /**
     * Création (script de démonstration). Colonnes : category_id, collection_id, name, slug, description,
     * gender, material, unit_cost_eur (centimes), image_url, is_active, created_at (facultatif).
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $this->execute(
            'INSERT INTO products (category_id, collection_id, name, slug, description, gender, material,
                                   unit_cost_eur, image_url, is_active, created_at)
             VALUES (:category_id, :collection_id, :name, :slug, :description, :gender, :material,
                     :unit_cost_eur, :image_url, :is_active, COALESCE(:created_at, CURRENT_TIMESTAMP))',
            [
                'category_id' => (int) $data['category_id'],
                'collection_id' => (int) $data['collection_id'],
                'name' => (string) $data['name'],
                'slug' => (string) $data['slug'],
                'description' => $data['description'] ?? null,
                'gender' => (string) $data['gender'],
                'material' => $data['material'] ?? null,
                'unit_cost_eur' => Money::fromCents((int) $data['unit_cost_eur']),
                'image_url' => $data['image_url'] ?? null,
                'is_active' => (int) ($data['is_active'] ?? 1),
                'created_at' => $data['created_at'] ?? null,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** Le slug existe-t-il (produit actif ou non) ? */
    public function slugExists(string $slug): bool
    {
        return $this->fetchValue('SELECT 1 FROM products WHERE slug = :slug', ['slug' => $slug]) !== null;
    }

    /**
     * Produits dont le slug commence par $prefix, avec ce qui empêche de les supprimer.
     * @return list<array{id:int, slug:string, has_orders:bool, has_reviews:bool}>
     */
    public function findBySlugPrefix(string $prefix): array
    {
        $rows = $this->fetchAll(
            "SELECT p.product_id, p.slug,
                    EXISTS (SELECT 1 FROM order_items oi JOIN product_variants v ON v.variant_id = oi.variant_id
                             WHERE v.product_id = p.product_id) AS has_orders,
                    EXISTS (SELECT 1 FROM reviews r WHERE r.product_id = p.product_id) AS has_reviews
               FROM products p
              WHERE p.slug LIKE :prefix ESCAPE '!'
              ORDER BY p.product_id",
            ['prefix' => self::likeStartsWith($prefix)]
        );
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['product_id'],
            'slug' => (string) $r['slug'],
            'has_orders' => (bool) $r['has_orders'],
            'has_reviews' => (bool) $r['has_reviews'],
        ], $rows);
    }

    /** @param list<int> $ids */
    public function deleteByIds(array $ids): int
    {
        [$in, $params] = self::inList($ids, 'p');
        return $in === null ? 0 : $this->execute("DELETE FROM products WHERE product_id IN ({$in})", $params);
    }

    /**
     * Clause WHERE et paramètres communs à list() et count().
     * @param array<string, mixed> $f
     * @return array{0:string, 1:array<string, mixed>}
     */
    private function where(array $f, string $currency): array
    {
        $sql = ['p.is_active = 1'];
        $params = ['currency' => $currency];

        if (isset($f['category'])) {
            $sql[] = '(c.slug = :category OR pc.slug = :category_family)'; // famille : ses sous-catégories
            $params['category'] = $f['category'];
            $params['category_family'] = $f['category'];
        }
        if (isset($f['category_id'])) {
            $sql[] = 'p.category_id = :category_id';
            $params['category_id'] = (int) $f['category_id'];
        }
        if (isset($f['collection'])) {
            $sql[] = 'p.collection_id = :collection';
            $params['collection'] = (int) $f['collection'];
        }
        if (isset($f['gender'])) {
            $sql[] = 'p.gender = :gender';
            $params['gender'] = $f['gender'];
        }
        if (isset($f['size']) || isset($f['color'])) {
            // Taille et coloris portés par une même variante active
            $variant = ['v.product_id = p.product_id', 'v.is_active = 1'];
            if (isset($f['size'])) {
                $variant[] = 'v.size = :size';
                $params['size'] = $f['size'];
            }
            if (isset($f['color'])) {
                $variant[] = 'v.color = :color';
                $params['color'] = $f['color'];
            }
            $sql[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE ' . implode(' AND ', $variant) . ')';
        }
        if (!empty($f['in_stock'])) {
            $sql[] = 'EXISTS (SELECT 1 FROM product_variants iv WHERE iv.product_id = p.product_id AND iv.is_active = 1 AND iv.stock_qty > 0)';
        }
        if (isset($f['min_price'])) {
            $sql[] = 'pp.price >= :min_price';
            $params['min_price'] = Money::fromCents((int) $f['min_price']);
        }
        if (isset($f['max_price'])) {
            $sql[] = 'pp.price <= :max_price';
            $params['max_price'] = Money::fromCents((int) $f['max_price']);
        }
        if (isset($f['q'])) {
            $sql[] = "p.name LIKE :q ESCAPE '!'";
            $params['q'] = self::likeContains((string) $f['q']);
        }
        if (isset($f['exclude_id'])) {
            $sql[] = 'p.product_id <> :exclude_id';
            $params['exclude_id'] = (int) $f['exclude_id'];
        }
        return [implode(' AND ', $sql), $params];
    }

    /** Ligne de liste : prix en centimes, in_stock booléen. */
    private static function map(array $r): array
    {
        return [
            'id' => (int) $r['product_id'],
            'name' => (string) $r['name'],
            'slug' => (string) $r['slug'],
            'gender' => (string) $r['gender'],
            'image_url' => self::nullableString($r['image_url']),
            'collection_id' => (int) $r['collection_id'],
            'category' => ['name' => (string) $r['category_name'], 'slug' => (string) $r['category_slug']],
            'price' => Money::toCents((string) $r['price']),
            'in_stock' => (bool) $r['in_stock'],
            'created_at' => (string) $r['created_at'],
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
