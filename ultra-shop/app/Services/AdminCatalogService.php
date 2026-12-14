<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Money;
use App\Core\Slug;
use App\Core\ValidationException;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductVariant;
use PDOException;

/**
 * Catalogue côté administration : produits (création, modification, activation), variantes et stock.
 * Rien n'est jamais supprimé : on désactive. Un produit désactivé (ou une variante) disparaît de la boutique,
 * et un panier qui le contient est refusé au devis et à la commande (ProductVariant::findActiveByIds).
 * Prix et coût ne touchent jamais les commandes passées : order_items garde ses propres copies.
 */
final class AdminCatalogService
{
    public const PER_PAGE = 20;
    public const GENDERS = ['women', 'men', 'unisex', 'kids'];
    public const STOCK_REASONS = ['restock', 'inventory_correction', 'damaged', 'other'];
    public const MAX_STOCK_DELTA = 100000;
    private const DESCRIPTION_MAX = 5000;

    public function __construct(
        private readonly Product $products = new Product(),
        private readonly ProductVariant $variants = new ProductVariant(),
        private readonly Price $prices = new Price(),
        private readonly Category $categories = new Category(),
        private readonly Collection $collections = new Collection(),
        private readonly ?Database $db = null,
    ) {
    }

    // ------------------------------------------------------------------ Lecture

    /** Listes des formulaires : catégories feuilles, collections, genres, devises, motifs de stock. */
    public function options(): array
    {
        return [
            'categories' => $this->categories->leaves(),
            'collections' => array_map(static fn (array $c): array => ['id' => $c['id'], 'name' => $c['name'], 'code' => $c['code']], $this->collections->all()),
            'genders' => self::GENDERS,
            'currencies' => Price::CURRENCIES,
            'stock_reasons' => self::STOCK_REASONS,
        ];
    }

    /**
     * Filtres : collection, category, active (1 | 0), q (nom ou slug) ; 20 par page.
     * @param array<string, mixed> $query
     */
    public function list(array $query): array
    {
        $int = static fn (mixed $v): ?int => is_scalar($v) && filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false ? (int) $v : null;
        $active = $query['active'] ?? null;
        $filters = [
            'collection_id' => $int($query['collection'] ?? null),
            'category_id' => $int($query['category'] ?? null),
            'active' => $active === '1' || $active === 1 ? true : ($active === '0' || $active === 0 ? false : null),
            'q' => is_string($query['q'] ?? null) && trim($query['q']) !== '' ? mb_substr(trim($query['q']), 0, 100) : null,
        ];
        $page = ReturnService::page($query['page'] ?? null);
        $result = $this->products->adminList($filters, $page, self::PER_PAGE);
        $items = array_map(static function (array $p): array {
            foreach ($p['prices'] as $currency => $cents) {
                $p['prices'][$currency] = $cents === null ? null : CatalogService::money($cents, $currency);
            }
            return $p;
        }, $result['items']);
        return [
            'items' => $items,
            'meta' => [
                'page' => $page, 'per_page' => self::PER_PAGE, 'total' => $result['total'],
                'pages' => (int) ceil($result['total'] / self::PER_PAGE),
            ],
        ];
    }

    /** Produit, ses prix, ses variantes (avec stock) et ce qui empêche de l'activer. @throws HttpException 404 */
    public function detail(int $productId): array
    {
        $product = $this->products->findForAdmin($productId) ?? throw HttpException::notFound('Product not found');
        $prices = $this->prices->forProduct($productId);
        $variants = $this->variants->listForAdmin($productId);
        $problems = self::activationProblems($prices, count(array_filter($variants, static fn (array $v): bool => $v['is_active'])));
        $product['unit_cost_eur'] = ['amount' => $product['unit_cost_eur'], 'input' => Money::fromCents($product['unit_cost_eur'])];
        $product['prices'] = [];
        foreach (Price::CURRENCIES as $currency) {
            $product['prices'][$currency] = isset($prices[$currency])
                ? CatalogService::money($prices[$currency], $currency) + ['input' => Money::fromCents($prices[$currency])]
                : null;
        }
        $product['variants'] = $variants;
        $product['activation_problems'] = array_values($problems);
        $product['created_at'] = Clock::iso($product['created_at']);
        $product['updated_at'] = Clock::iso($product['updated_at']);
        return $product;
    }

    // ------------------------------------------------------------------ Produits

    /**
     * Création : toujours inactive (aucune variante encore). Slug généré une fois, puis immuable.
     * @throws ValidationException 422
     */
    public function create(array $input, int $adminId): array
    {
        [$data, $prices] = $this->validateProduct($input);
        $productId = $this->db()->transaction(function () use ($data, $prices): int {
            $slug = Slug::unique(Slug::from($data['name']), fn (string $s): bool => $this->products->slugExists($s));
            try {
                $id = $this->products->create($data + ['slug' => $slug, 'is_active' => 0]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') { // même slug créé au même instant par un autre admin
                    throw new ValidationException(['name' => 'Please try again.'], 'Please try again.', 409);
                }
                throw $e;
            }
            foreach ($prices as $currency => $cents) {
                $this->prices->set($id, $currency, $cents);
            }
            return $id;
        });
        $detail = $this->detail($productId);
        AuditLog::record($adminId, 'product.create', 'product', $productId, [], [
            'name' => $detail['name'], 'slug' => $detail['slug'], 'unit_cost_eur' => $detail['unit_cost_eur']['input'],
            'prices' => array_map(static fn (int $c): string => Money::fromCents($c), $prices), 'is_active' => false,
        ]);
        return $detail;
    }

    /**
     * Modification des champs de la liste blanche et des 3 prix (le slug ne change jamais).
     * @throws ValidationException 422 | HttpException 404
     */
    public function update(int $productId, array $input, int $adminId): array
    {
        [$data, $prices] = $this->validateProduct($input);
        $changes = $this->db()->transaction(function () use ($productId, $data, $prices): array {
            $this->products->lockById($productId) ?? throw HttpException::notFound('Product not found');
            $before = (array) $this->products->findForAdmin($productId);
            $oldPrices = $this->prices->forProduct($productId);
            $this->products->update($productId, $data);
            foreach ($prices as $currency => $cents) {
                $this->prices->set($productId, $currency, $cents);
            }
            // Résumé des seuls champs modifiés (journal d'audit)
            $diff = ['before' => [], 'after' => []];
            foreach ($data as $key => $value) {
                if (($before[$key] ?? null) !== $value) {
                    $diff['before'][$key] = $key === 'unit_cost_eur' ? Money::fromCents((int) $before[$key]) : ($key === 'description' ? '(text)' : $before[$key]);
                    $diff['after'][$key] = $key === 'unit_cost_eur' ? Money::fromCents($value) : ($key === 'description' ? '(text)' : $value);
                }
            }
            foreach ($prices as $currency => $cents) {
                if (($oldPrices[$currency] ?? null) !== $cents) {
                    $diff['before']["price_{$currency}"] = isset($oldPrices[$currency]) ? Money::fromCents($oldPrices[$currency]) : null;
                    $diff['after']["price_{$currency}"] = Money::fromCents($cents);
                }
            }
            return $diff;
        });
        AuditLog::record($adminId, 'product.update', 'product', $productId, $changes['before'], $changes['after']);
        return $this->detail($productId);
    }

    /**
     * Activation : seulement avec les 3 prix et au moins une variante active. Désactivation : toujours possible.
     * Sous le verrou du produit (les changements de variantes prennent le même verrou).
     * @throws ValidationException 422 (conditions), 409 (déjà dans cet état) | HttpException 404
     */
    public function setActive(int $productId, mixed $active, int $adminId): array
    {
        $active = self::bool($active, 'is_active');
        $this->db()->transaction(function () use ($productId, $active): void {
            $product = $this->products->lockById($productId) ?? throw HttpException::notFound('Product not found');
            if ($product['is_active'] === $active) {
                $message = $active ? 'This product is already active.' : 'This product is already inactive.';
                throw new ValidationException(['is_active' => $message], $message, 409);
            }
            if ($active) {
                $problems = self::activationProblems($this->prices->forProduct($productId), $this->variants->countActiveForProduct($productId));
                if ($problems !== []) {
                    throw new ValidationException($problems, 'This product cannot be activated yet.');
                }
            }
            $this->products->setActive($productId, $active);
        });
        AuditLog::record($adminId, $active ? 'product.activate' : 'product.deactivate', 'product', $productId, ['is_active' => !$active], ['is_active' => $active]);
        return $this->detail($productId);
    }

    // ------------------------------------------------------------------ Variantes et stock

    /**
     * Nouvelle variante (taille, coloris, SKU unique), active, stock initial facultatif.
     * @throws ValidationException 422 | HttpException 404
     */
    public function addVariant(int $productId, array $input, int $adminId): array
    {
        $data = self::validateVariant($input);
        $variantId = $this->db()->transaction(function () use ($productId, $data): int {
            $this->products->lockById($productId) ?? throw HttpException::notFound('Product not found');
            $errors = [];
            if ($this->variants->skuExists($data['sku'])) {
                $errors['sku'] = 'This SKU is already used.';
            }
            if ($this->variants->comboExists($productId, $data['size'], $data['color'])) {
                $errors['size'] = 'This size and colour already exist for this product.';
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            try {
                return $this->variants->create($productId, $data['sku'], $data['size'], $data['color'], $data['stock'], true);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') { // créé au même instant ailleurs
                    throw new ValidationException(['sku' => 'This SKU or size and colour is already used.']);
                }
                throw $e;
            }
        });
        AuditLog::record($adminId, 'variant.create', 'variant', $variantId, [], ['product_id' => $productId] + $data);
        return (array) $this->variants->findForAdmin($variantId);
    }

    /**
     * Active ou désactive une variante (verrou du produit, puis de la variante).
     * Désactiver la dernière variante active d'un produit actif est permis, avec un avertissement.
     * @throws ValidationException 409 (déjà dans cet état) | HttpException 404
     */
    public function setVariantActive(int $variantId, mixed $active, int $adminId): array
    {
        $active = self::bool($active, 'is_active');
        $variant = $this->variants->findForAdmin($variantId) ?? throw HttpException::notFound('Variant not found');
        $warning = $this->db()->transaction(function () use ($variant, $variantId, $active): ?string {
            $product = $this->products->lockById($variant['product_id']) ?? throw HttpException::notFound('Product not found');
            $locked = $this->variants->lockForUpdate([$variantId])[$variantId] ?? throw HttpException::notFound('Variant not found');
            if ($locked['is_active'] === $active || !$this->variants->setActive($variantId, $active)) {
                $message = $active ? 'This variant is already active.' : 'This variant is already inactive.';
                throw new ValidationException(['is_active' => $message], $message, 409);
            }
            if (!$active && $product['is_active'] && $this->variants->countActiveForProduct($variant['product_id']) === 0) {
                return 'The product is still active but has no active variant left: it can no longer be bought.';
            }
            return null;
        });
        AuditLog::record($adminId, $active ? 'variant.activate' : 'variant.deactivate', 'variant', $variantId, ['is_active' => !$active], ['is_active' => $active, 'product_id' => $variant['product_id']]);
        return ['variant' => $this->variants->findForAdmin($variantId), 'warning' => $warning];
    }

    /**
     * Ajustement de stock : delta entier non nul et motif. stock_qty = stock_qty + delta, jamais sous 0
     * (UPDATE conditionnel, sous le verrou de la variante). Le motif est gardé dans le journal d'audit.
     * @throws ValidationException 422 | HttpException 404
     */
    public function adjustStock(int $variantId, array $input, int $adminId): array
    {
        [$delta, $reason] = self::validateStockAdjustment($input);
        $before = $this->db()->transaction(function () use ($variantId, $delta): int {
            $locked = $this->variants->lockForUpdate([$variantId])[$variantId] ?? throw HttpException::notFound('Variant not found');
            if (!$this->variants->adjustStock($variantId, $delta)) {
                throw new ValidationException(['delta' => "Stock cannot go below 0 (current stock: {$locked['stock_qty']})."]);
            }
            return $locked['stock_qty'];
        });
        AuditLog::record($adminId, 'variant.stock', 'variant', $variantId, ['stock_qty' => $before], ['stock_qty' => $before + $delta, 'delta' => $delta, 'reason' => $reason]);
        return (array) $this->variants->findForAdmin($variantId);
    }

    // ------------------------------------------------------------------ Règles (fonctions pures, testées)

    /**
     * Ce qui manque pour activer un produit : champ => message (vide = activable).
     * @param array<string, int> $prices devise => centimes
     * @return array<string, string>
     */
    public static function activationProblems(array $prices, int $activeVariants): array
    {
        $problems = [];
        $missing = array_diff(Price::CURRENCIES, array_keys(array_filter($prices, static fn (int $c): bool => $c > 0)));
        if ($missing !== []) {
            $problems['prices'] = 'A price is required in ' . implode(', ', $missing) . '.';
        }
        if ($activeVariants < 1) {
            $problems['variants'] = 'Add or activate at least one variant first.';
        }
        return $problems;
    }

    /**
     * Champs d'un produit (liste blanche), sans base : [données, prix par devise en centimes].
     * @return array{0:array<string, mixed>, 1:array<string, int>}
     * @throws ValidationException 422 (fields : name, category_id, ..., prices.EUR)
     */
    public static function validateProductFields(array $in): array
    {
        $errors = [];
        $text = static function (string $key, int $max, bool $required) use ($in, &$errors): ?string {
            $v = $in[$key] ?? null;
            if ($v !== null && !is_string($v)) {
                $errors[$key] = 'Must be a text value.';
                return null;
            }
            $v = $v === null ? '' : trim($v);
            if ($v === '') {
                if ($required) {
                    $errors[$key] = 'This field is required.';
                }
                return null;
            }
            if (mb_strlen($v) > $max) {
                $errors[$key] = "Must be at most {$max} characters.";
            }
            return $v;
        };
        $id = static function (string $key) use ($in, &$errors): int {
            $v = $in[$key] ?? null;
            if (is_scalar($v) && filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                return (int) $v;
            }
            $errors[$key] = 'This field is required.';
            return 0;
        };

        $data = [
            'name' => $text('name', 150, true),
            'category_id' => $id('category_id'),
            'collection_id' => $id('collection_id'),
            'gender' => $text('gender', 10, true),
            'material' => $text('material', 100, false),
            'description' => $text('description', self::DESCRIPTION_MAX, false),
            'image_url' => $text('image_url', 255, false),
        ];
        if ($data['gender'] !== null && !in_array($data['gender'], self::GENDERS, true)) {
            $errors['gender'] = 'Choose women, men, unisex or kids.';
        }
        $imageError = $data['image_url'] === null ? null : self::imageUrlError($data['image_url']);
        if ($imageError !== null) {
            $errors['image_url'] = $imageError;
        }
        $cost = Money::parsePositive($in['unit_cost_eur'] ?? null);
        if ($cost === null) {
            $errors['unit_cost_eur'] = 'Enter a cost above 0, like 12.50 (dot, at most 2 decimals).';
        }
        $data['unit_cost_eur'] = $cost ?? 0;

        $prices = [];
        $input = is_array($in['prices'] ?? null) ? $in['prices'] : [];
        foreach (Price::CURRENCIES as $currency) {
            $cents = Money::parsePositive($input[$currency] ?? null);
            if ($cents === null) {
                $errors["prices.{$currency}"] = "Enter a {$currency} price above 0, like 49.90 (dot, at most 2 decimals).";
            } else {
                $prices[$currency] = $cents;
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [$data, $prices];
    }

    /**
     * image_url : adresse http(s):// ou chemin du site commençant par "/" ; tout autre schéma est refusé
     * (javascript:, data:, //autre-site...). null si valide.
     */
    public static function imageUrlError(string $url): ?string
    {
        $refused = 'Use an http(s):// address or a path starting with "/" (javascript: and data: are refused).';
        if (preg_match('/[\x00-\x20\x7F"\'<>\\\\`]/', $url)) {
            return 'Spaces, quotes and < > are not allowed.';
        }
        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? $refused : null;
        }
        if (preg_match('#^https?://[A-Za-z0-9.-]+(:\d{1,5})?(/|$)#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return null;
        }
        return $refused;
    }

    /**
     * Variante : SKU (majuscules, chiffres, - et _, 3 à 40), taille (1 à 10), coloris (1 à 40), stock initial (0 à 100000).
     * @return array{sku:string, size:string, color:string, stock:int}
     */
    public static function validateVariant(array $in): array
    {
        $str = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $sku = strtoupper($str('sku'));
        $size = $str('size');
        $color = $str('color');
        $stockRaw = $in['stock'] ?? 0;
        $errors = [];
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,39}$/', $sku)) {
            $errors['sku'] = 'SKU: 3 to 40 letters, digits, - or _.';
        }
        if ($size === '' || mb_strlen($size) > 10) {
            $errors['size'] = 'Size: 1 to 10 characters.';
        }
        if ($color === '' || mb_strlen($color) > 40) {
            $errors['color'] = 'Colour: 1 to 40 characters.';
        }
        $stock = $stockRaw === '' || $stockRaw === null ? 0 : filter_var($stockRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_STOCK_DELTA]]);
        if (!is_scalar($stockRaw ?? 0) || $stock === false) {
            $errors['stock'] = 'Initial stock: a whole number from 0 to ' . self::MAX_STOCK_DELTA . '.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return ['sku' => $sku, 'size' => $size, 'color' => $color, 'stock' => (int) $stock];
    }

    /**
     * Ajustement : delta entier non nul (-100000 à 100000), motif de la liste.
     * @return array{0:int, 1:string}
     */
    public static function validateStockAdjustment(array $in): array
    {
        $errors = [];
        $raw = $in['delta'] ?? null;
        $delta = is_scalar($raw) ? filter_var($raw, FILTER_VALIDATE_INT) : false;
        if ($delta === false || $delta === 0 || abs($delta) > self::MAX_STOCK_DELTA) {
            $errors['delta'] = 'Enter a whole number other than 0 (e.g. 10 or -3).';
        }
        $reason = is_string($in['reason'] ?? null) ? trim($in['reason']) : '';
        if (!in_array($reason, self::STOCK_REASONS, true)) {
            $errors['reason'] = 'Choose a reason.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [(int) $delta, $reason];
    }

    /** true | false | 1 | 0 | "1" | "0" | "true" | "false" ; sinon 422 */
    public static function bool(mixed $value, string $field): bool
    {
        return match ($value) {
            true, 1, '1', 'true' => true,
            false, 0, '0', 'false' => false,
            default => throw new ValidationException([$field => 'Must be true or false.']),
        };
    }

    /** Champs validés + contrôles en base (catégorie feuille, collection existante). */
    private function validateProduct(array $input): array
    {
        [$data, $prices] = self::validateProductFields($input);
        $errors = [];
        if (!$this->categories->isLeaf($data['category_id'])) {
            $errors['category_id'] = 'Choose a sub-category (a family cannot hold products).';
        }
        if ($this->collections->findById($data['collection_id']) === null) {
            $errors['collection_id'] = 'Unknown collection.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [$data, $prices];
    }

    private function db(): Database
    {
        return $this->db ?? Database::instance();
    }
}
