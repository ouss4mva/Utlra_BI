<?php

declare(strict_types=1);

/*
 * Catalogue de démonstration : 12 produits "demo-", leurs variantes et leurs prix EUR / GBP / USD.
 *   php scripts/seed_demo_catalog.php           crée les produits absents (rejouable)
 *   php scripts/seed_demo_catalog.php --purge   supprime les produits demo- jamais commandés ni notés
 * Aucun SQL ici : tout passe par les Models. Le vrai catalogue viendra du générateur de données.
 * Prérequis : données de référence chargées (database/ultra_reference_data.sql).
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Database;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductVariant;

const DEMO_PREFIX = 'demo-';
const SIZES = ['XS', 'S', 'M', 'L', 'XL'];
const JACKET_SIZES = ['S', 'M', 'L', 'XL', 'XXL'];

/*
 * n, slug, nom, sous-catégorie, collection, genre, matière, coût (centimes EUR),
 * prix en centimes [EUR, GBP, USD], coloris, tailles, stock : normal | sold_out | low
 */
$catalog = [
    [1, 'essential-cotton-tee', 'Essential Cotton Tee', 't-shirts', 'SS26', 'unisex', '100% organic cotton', 550, [1999, 1799, 2199, 21900], ['White', 'Black', 'Navy'], SIZES, 'normal'],
    [2, 'striped-breton-tee', 'Striped Breton Tee', 't-shirts', 'SS25', 'women', 'Cotton jersey', 720, [2999, 2599, 3299, 32900], ['Navy', 'Red'], SIZES, 'normal'],
    [3, 'oxford-shirt', 'Oxford Button-Down Shirt', 'shirts', 'AW25', 'men', 'Cotton oxford', 1350, [4999, 4299, 5499, 54900], ['White', 'Light Blue'], SIZES, 'normal'],
    [4, 'relaxed-linen-shirt', 'Relaxed Linen Shirt', 'shirts', 'SS26', 'women', '100% linen', 1600, [5499, 4799, 5999, 59900], ['Sand', 'White', 'Olive'], SIZES, 'normal'],
    [5, 'merino-crew-sweater', 'Merino Crew Sweater', 'knitwear', 'AW26', 'unisex', 'Extra-fine merino wool', 2400, [6999, 5999, 7699, 75900], ['Grey', 'Navy', 'Burgundy'], SIZES, 'normal'],
    [6, 'slim-selvedge-jeans', 'Slim Selvedge Jeans', 'jeans', 'AW26', 'men', 'Japanese selvedge denim', 2600, [7900, 6900, 8700, 85900], ['Indigo', 'Black'], SIZES, 'normal'],
    [7, 'wide-leg-jeans', 'Wide-Leg High-Rise Jeans', 'jeans', 'SS26', 'women', 'Rigid cotton denim', 2800, [8900, 7700, 9800, 96900], ['Light Blue', 'Indigo'], SIZES, 'normal'],
    [8, 'kids-stretch-jeans', 'Kids Stretch Jeans', 'jeans', 'AW25', 'kids', 'Stretch denim', 1100, [3499, 2999, 3899, 37900], ['Indigo', 'Grey'], SIZES, 'normal'],
    [9, 'tapered-chino-trousers', 'Tapered Chino Trousers', 'trousers', 'SS25', 'men', 'Cotton twill', 1700, [5999, 5199, 6599, 64900], ['Beige', 'Navy', 'Olive'], SIZES, 'normal'],
    [10, 'pleated-midi-skirt', 'Pleated Midi Skirt', 'skirts', 'AW26', 'women', 'Recycled polyester', 1500, [4999, 4299, 5499, 54900], ['Black', 'Camel'], SIZES, 'normal'],
    [11, 'quilted-puffer-jacket', 'Quilted Puffer Jacket', 'jackets', 'AW26', 'unisex', 'Recycled nylon, synthetic fill', 4200, [12900, 10900, 13900, 139900], ['Black', 'Khaki'], JACKET_SIZES, 'sold_out'],
    [12, 'wool-blend-overcoat', 'Wool Blend Overcoat', 'coats', 'AW26', 'women', '70% wool, 30% polyamide', 6500, [19900, 16900, 21900, 215900], ['Camel', 'Charcoal'], SIZES, 'low'],
];

/** Stock déterministe : quelques tailles en rupture pour "normal", 1 à 3 pour "low", 0 pour "sold_out". */
function demoStock(string $rule, int $productNo, int $index, string $sku): int
{
    return match ($rule) {
        'sold_out' => 0,
        'low' => 1 + crc32($sku) % 3,
        default => ($index + $productNo) % 6 === 0 ? 0 : 2 + crc32($sku) % 23,
    };
}

function demoSku(int $n, string $size, string $color): string
{
    return sprintf('DEMO-%02d-%s-%s', $n, $size, strtoupper(substr((string) preg_replace('/[^A-Za-z]/', '', $color), 0, 3)));
}

$db = Database::instance();
$products = new Product();

// ---------------------------------------------------------------- --purge
if (in_array('--purge', $argv, true)) {
    $demo = $products->findBySlugPrefix(DEMO_PREFIX);
    $deletable = array_values(array_filter($demo, static fn (array $p): bool => !$p['has_orders'] && !$p['has_reviews']));
    $kept = array_values(array_filter($demo, static fn (array $p): bool => $p['has_orders'] || $p['has_reviews']));
    $ids = array_column($deletable, 'id');

    $db->transaction(static function () use ($ids): void {
        (new Price())->deleteForProducts($ids);
        (new ProductVariant())->deleteForProducts($ids);
        (new Product())->deleteByIds($ids);
    });

    echo 'Deleted ' . count($ids) . ' demo product(s) with their variants and prices.' . PHP_EOL;
    foreach ($kept as $p) {
        echo "Kept {$p['slug']}: " . ($p['has_orders'] ? 'already ordered' : 'has reviews') . PHP_EOL;
    }
    exit(0);
}

// ---------------------------------------------------------------- création
$categories = new Category();
$collections = new Collection();
$created = 0;
$skipped = 0;

foreach ($catalog as [$n, $slug, $name, $categorySlug, $collectionCode, $gender, $material, $cost, $prices, $colors, $sizes, $rule]) {
    $slug = DEMO_PREFIX . $slug;
    if ($products->slugExists($slug)) {
        $skipped++;
        continue;
    }
    $category = $categories->findBySlug($categorySlug);
    $collection = $collections->findByCode($collectionCode);
    if ($category === null || $collection === null) {
        fwrite(STDERR, "Missing reference data ({$categorySlug} / {$collectionCode}): load database/ultra_reference_data.sql first." . PHP_EOL);
        exit(1);
    }

    $db->transaction(static function () use ($n, $slug, $name, $category, $collection, $gender, $material, $cost, $prices, $colors, $sizes, $rule): void {
        $productId = (new Product())->create([
            'category_id' => $category['id'],
            'collection_id' => $collection['id'],
            'name' => $name,
            'slug' => $slug,
            'description' => "{$name} from the {$collection['name']} collection. Demo product.",
            'gender' => $gender,
            'material' => $material,
            'unit_cost_eur' => $cost,
            'image_url' => null,
            // Dates étalées après le lancement de la collection : le tri "newest" a un sens
            'created_at' => date('Y-m-d H:i:s', strtotime($collection['launch_date'] . ' 09:00:00') + $n * 3600),
        ]);
        foreach (['EUR', 'GBP', 'USD', 'MAD'] as $i => $currency) {
            (new Price())->set($productId, $currency, $prices[$i]);
        }
        $variants = new ProductVariant();
        $index = 0;
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                $sku = demoSku($n, $size, $color);
                $variants->create($productId, $sku, $size, $color, demoStock($rule, $n, $index++, $sku));
            }
        }
    });
    $created++;
}

echo "Created {$created} demo product(s), {$skipped} already present." . PHP_EOL;
