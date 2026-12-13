<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Money;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;

/**
 * Règles du catalogue, communes à toutes les pages et à l'API.
 *  - Un produit est visible s'il est actif ET a un prix dans la devise demandée.
 *  - in_stock : au moins une variante active avec un stock > 0.
 *  - Le stock exact ne sort jamais d'ici : seulement available / low_stock / in_stock.
 * Les montants sortent en centimes, avec leur version affichable (Money::format).
 */
final class CatalogService
{
    public const GENDERS = ['women', 'men', 'unisex', 'kids'];
    public const DEFAULT_PER_PAGE = 12;
    public const MAX_PER_PAGE = 48;
    public const LOW_STOCK = 3;
    /** Ordre d'affichage des tailles ; les autres viennent après, dans l'ordre naturel. */
    public const SIZE_ORDER = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];

    public function __construct(
        private readonly Product $products = new Product(),
        private readonly ProductVariant $variants = new ProductVariant(),
        private readonly Category $categories = new Category(),
        private readonly Collection $collections = new Collection(),
        private readonly Review $reviews = new Review(),
    ) {
    }

    /**
     * Recherche paginée. Les paramètres invalides sont ramenés à une valeur sûre (jamais d'erreur).
     * @param array<string, mixed> $query paramètres bruts (?category=jeans&size=M&max_price=80...)
     * @return array{items:list<array<string, mixed>>, meta:array{page:int, per_page:int, total:int, pages:int}, filters:array<string, mixed>}
     */
    public function search(array $query, string $currency): array
    {
        $n = self::normalize($query);
        $total = $this->products->count($n['filters'], $currency);
        $rows = $total === 0 ? [] : $this->products->list($n['filters'], $n['sort'], $n['page'], $n['per_page'], $currency);

        return [
            'items' => array_map(fn (array $r): array => self::card($r, $currency), $rows),
            'meta' => [
                'page' => $n['page'],
                'per_page' => $n['per_page'],
                'total' => $total,
                'pages' => max(1, (int) ceil($total / $n['per_page'])),
            ],
            'filters' => self::appliedFilters($n),
        ];
    }

    /**
     * Fiche produit : null si le produit n'existe pas, est inactif ou n'a pas de prix dans $currency.
     * @return array<string, mixed>|null
     */
    public function detail(string $slug, string $currency): ?array
    {
        $product = $this->products->findBySlug($slug, $currency);
        if ($product === null || $product['price'] === null) {
            return null;
        }

        $colors = self::groupVariants($this->variants->listByProduct($product['id']));
        $available = false;
        foreach ($colors as $color) {
            foreach ($color['sizes'] as $size) {
                $available = $available || $size['available'];
            }
        }

        return [
            'id' => $product['id'],
            'name' => $product['name'],
            'slug' => $product['slug'],
            'description' => $product['description'],
            'gender' => $product['gender'],
            'material' => $product['material'],
            'image_url' => $product['image_url'],
            'category' => $product['category'],
            'family' => $product['family'],
            'collection' => $product['collection'],
            'price' => self::money($product['price'], $currency),
            'available' => $available,
            'colors' => $colors,
            'rating' => $this->reviews->summaryForProduct($product['id']),
            // Dates en ISO 8601 UTC : affichées dans le fuseau du navigateur
            'reviews' => array_map(
                static fn (array $r): array => ['created_at' => Clock::iso($r['created_at'])] + $r,
                $this->reviews->latestForProduct($product['id'], 5)
            ),
            'related' => array_map(
                fn (array $r): array => self::card($r, $currency),
                $this->products->related($product, $currency, 4)
            ),
        ];
    }

    /** Valeurs possibles des filtres de la boutique. @return array<string, mixed> */
    public function filters(): array
    {
        $facets = $this->variants->facets();
        return [
            'categories' => $this->categories->tree(),
            'collections' => array_map(static fn (array $c): array => [
                'id' => $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'launch_date' => $c['launch_date'],
            ], $this->collections->all()),
            'genders' => self::GENDERS,
            'sizes' => self::sortSizes($facets['sizes']),
            'colors' => $facets['colors'],
            'sorts' => array_keys(Product::SORTS),
            'per_page' => ['default' => self::DEFAULT_PER_PAGE, 'max' => self::MAX_PER_PAGE],
        ];
    }

    /**
     * Accueil : collection courante et 8 de ses produits en stock (les plus récents) ;
     * si elle n'en a aucun, les 8 produits en stock les plus récents.
     * @return array{collection:?array, products:list<array<string, mixed>>, fallback:bool}
     */
    public function home(string $currency, string $today): array
    {
        $collection = $this->collections->current($today);
        $rows = $collection === null ? [] : $this->products->list(['collection' => $collection['id'], 'in_stock' => true], 'newest', 1, 8, $currency);
        $fallback = $rows === [];
        if ($fallback) {
            $rows = $this->products->list(['in_stock' => true], 'newest', 1, 8, $currency);
        }
        return [
            'collection' => $collection,
            'products' => array_map(fn (array $r): array => self::card($r, $currency), $rows),
            'fallback' => $fallback,
        ];
    }

    /**
     * Nettoie les paramètres de recherche ; toute valeur invalide est ignorée ou bornée.
     * @param array<string, mixed> $q
     * @return array{filters:array<string, mixed>, sort:string, page:int, per_page:int}
     */
    public static function normalize(array $q): array
    {
        $str = static fn (string $key): ?string => isset($q[$key]) && is_string($q[$key]) && trim($q[$key]) !== '' ? trim($q[$key]) : null;
        $filters = [];

        $category = $str('category');
        if ($category !== null && preg_match('/^[a-z0-9-]{1,100}$/', strtolower($category))) {
            $filters['category'] = strtolower($category);
        }
        $collection = self::positiveInt($str('collection'));
        if ($collection !== null) {
            $filters['collection'] = $collection;
        }
        $gender = strtolower((string) $str('gender'));
        if (in_array($gender, self::GENDERS, true)) {
            $filters['gender'] = $gender;
        }
        $size = $str('size');
        if ($size !== null && preg_match('/^[A-Za-z0-9]{1,10}$/', $size)) {
            $filters['size'] = strtoupper($size);
        }
        $color = $str('color');
        if ($color !== null && preg_match('/^[\p{L}][\p{L} \-]{0,39}$/u', $color)) {
            $filters['color'] = $color;
        }
        $min = self::cents($str('min_price'));
        $max = self::cents($str('max_price'));
        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }
        if ($min !== null) {
            $filters['min_price'] = $min;
        }
        if ($max !== null) {
            $filters['max_price'] = $max;
        }
        $text = $str('q');
        if ($text !== null) {
            $filters['q'] = mb_substr((string) preg_replace('/\s+/u', ' ', $text), 0, 100);
        }

        $sort = $str('sort');
        $perPage = self::positiveInt($str('per_page')) ?? self::DEFAULT_PER_PAGE;
        return [
            'filters' => $filters,
            'sort' => $sort !== null && array_key_exists($sort, Product::SORTS) ? $sort : 'newest',
            'page' => min(self::positiveInt($str('page')) ?? 1, 10000),
            'per_page' => min($perPage, self::MAX_PER_PAGE),
        ];
    }

    /** Montant affichable : {"amount":7900,"currency":"EUR","formatted":"€79.00"} */
    public static function money(int $cents, string $currency): array
    {
        return ['amount' => $cents, 'currency' => $currency, 'formatted' => Money::format($cents, $currency)];
    }

    /** Carte produit (liste, accueil, produits liés). */
    private static function card(array $r, string $currency): array
    {
        return [
            'id' => $r['id'],
            'name' => $r['name'],
            'slug' => $r['slug'],
            'gender' => $r['gender'],
            'category' => $r['category'],
            'collection_id' => $r['collection_id'],
            'image_url' => $r['image_url'],
            'price' => self::money($r['price'], $currency),
            'in_stock' => $r['in_stock'],
        ];
    }

    /**
     * Variantes groupées par coloris, tailles triées ; le stock devient available / low_stock.
     * @param list<array{id:int, size:string, color:string, stock_qty:int}> $variants
     * @return list<array{color:string, available:bool, sizes:list<array{variant_id:int, size:string, available:bool, low_stock:bool}>}>
     */
    private static function groupVariants(array $variants): array
    {
        $byColor = [];
        foreach ($variants as $v) {
            $byColor[$v['color']][] = [
                'variant_id' => $v['id'],
                'size' => $v['size'],
                'available' => $v['stock_qty'] > 0,
                'low_stock' => $v['stock_qty'] > 0 && $v['stock_qty'] <= self::LOW_STOCK,
            ];
        }
        $colors = [];
        foreach ($byColor as $color => $sizes) {
            usort($sizes, static fn (array $a, array $b): int => self::sizeRank($a['size']) <=> self::sizeRank($b['size']) ?: strnatcmp($a['size'], $b['size']));
            $colors[] = [
                'color' => (string) $color,
                'available' => in_array(true, array_column($sizes, 'available'), true),
                'sizes' => $sizes,
            ];
        }
        return $colors;
    }

    /** @param list<string> $sizes */
    private static function sortSizes(array $sizes): array
    {
        usort($sizes, static fn (string $a, string $b): int => self::sizeRank($a) <=> self::sizeRank($b) ?: strnatcmp($a, $b));
        return $sizes;
    }

    private static function sizeRank(string $size): int
    {
        $rank = array_search(strtoupper($size), self::SIZE_ORDER, true);
        return $rank === false ? count(self::SIZE_ORDER) : (int) $rank;
    }

    /** Filtres retenus, tels que l'interface doit les réafficher (prix en texte décimal). */
    private static function appliedFilters(array $n): array
    {
        $f = $n['filters'];
        foreach (['min_price', 'max_price'] as $key) {
            if (isset($f[$key])) {
                $f[$key] = Money::fromCents($f[$key]);
            }
        }
        return $f + ['sort' => $n['sort'], 'page' => $n['page'], 'per_page' => $n['per_page']];
    }

    private static function positiveInt(?string $value): ?int
    {
        if ($value === null || !preg_match('/^\d{1,9}$/', $value)) {
            return null;
        }
        $int = (int) $value;
        return $int >= 1 ? $int : null;
    }

    /** "80" | "79.9" | "79.99" -> centimes ; autre chose ("abc", "-5", "1e3") -> null */
    private static function cents(?string $value): ?int
    {
        return $value !== null && preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value) ? Money::toCents($value) : null;
    }
}
