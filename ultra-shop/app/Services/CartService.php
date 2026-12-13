<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\ProductVariant;

/**
 * Panier en session : uniquement [variant_id => quantité]. Jamais de prix, de nom ni de stock en session :
 * tout est relu en base (une requête) à chaque lecture, dans la devise courante.
 * Règles : quantité entière de 1 à MAX_QUANTITY par ligne, MAX_LINES lignes au plus, jamais plus que le stock.
 * Invariant du récapitulatif : total = sous-total - remise + livraison, en centimes entiers.
 */
final class CartService
{
    public const SESSION_KEY = 'cart';
    public const MAX_QUANTITY = 10;
    public const MAX_LINES = 20;

    /** Avertissements produits par add / update pendant cette requête. @var list<string> */
    private array $notices = [];

    public function __construct(
        private readonly ProductVariant $variants = new ProductVariant(),
        private readonly CurrencyContext $currency = new CurrencyContext(),
        private readonly CouponService $coupons = new CouponService(),
        private readonly ?ShippingService $shipping = null,
    ) {
    }

    /** Lignes du panier en session [variant_id => quantité], pour le contrôleur de commande (sans SQL). */
    public static function sessionItems(): array
    {
        return Session::exists() ? self::items() : [];
    }

    /** Nombre d'articles, lu dans la session seule (badge de l'en-tête) : aucune requête SQL. */
    public static function count(): int
    {
        return Session::exists() ? array_sum(self::items()) : 0;
    }

    /**
     * Lignes du panier dans la devise courante. Les lignes devenues invalides sont corrigées en session :
     * variante inactive, sans prix dans la devise ou épuisée -> retirée ; quantité > stock -> ramenée au stock.
     * @return array{currency:string, lines:list<array{variant_id:int, product_id:int, name:string, slug:string,
     *               size:string, color:string, image_url:?string, unit_price:int, quantity:int, line_total:int}>,
     *               warnings:list<string>, subtotal:int, item_count:int}  montants en centimes
     */
    public function get(): array
    {
        $currency = $this->currency->current();
        $items = Session::exists() ? self::items() : [];
        $variants = $items === [] ? [] : $this->variants->findActiveByIds(array_keys($items), $currency);

        $lines = [];
        $warnings = $this->notices;
        $changed = false;
        foreach ($items as $id => $quantity) {
            $variant = $variants[$id] ?? null;
            $problem = match (true) {
                $variant === null => 'An item in your cart is no longer available and was removed.',
                $variant['price'] === null => self::label($variant) . " is not sold in {$currency} and was removed from your cart.",
                $variant['stock_qty'] <= 0 => self::label($variant) . ' is sold out and was removed from your cart.',
                default => null,
            };
            if ($problem !== null) {
                unset($items[$id]);
                $warnings[] = $problem;
                $changed = true;
                continue;
            }
            if ($quantity > $variant['stock_qty']) {
                $quantity = $items[$id] = $variant['stock_qty'];
                $warnings[] = self::onlyLeft($variant);
                $changed = true;
            }
            $lines[] = [
                'variant_id' => $id,
                'product_id' => $variant['product_id'],
                'name' => $variant['name'],
                'slug' => $variant['slug'],
                'size' => $variant['size'],
                'color' => $variant['color'],
                'image_url' => $variant['image_url'],
                'unit_price' => $variant['price'],
                'quantity' => $quantity,
                'line_total' => $variant['price'] * $quantity,
            ];
        }
        if ($changed) {
            self::save($items);
        }

        return [
            'currency' => $currency,
            'lines' => $lines,
            'warnings' => array_values(array_unique($warnings)),
            'subtotal' => array_sum(array_column($lines, 'line_total')),
            'item_count' => array_sum(array_column($lines, 'quantity')),
        ];
    }

    /**
     * Ajoute une variante ; la même variante ajoutée deux fois cumule les quantités.
     * @throws ValidationException 422 (quantité, variante indisponible ou épuisée, panier plein)
     */
    public function add(mixed $variantId, mixed $quantity): void
    {
        $id = self::parseVariantId($variantId);
        $quantity = self::parseQuantity($quantity, 1);

        $variant = $this->variants->findActiveWithPrice($id, $this->currency->current());
        if ($variant === null) {
            throw new ValidationException(['variant_id' => 'This product is not available.']);
        }
        if ($variant['stock_qty'] <= 0) {
            throw new ValidationException(['variant_id' => 'This size is sold out.']);
        }

        $items = self::items();
        if (!isset($items[$id]) && count($items) >= self::MAX_LINES) {
            throw new ValidationException(['variant_id' => 'Your cart is full (' . self::MAX_LINES . ' different items maximum).']);
        }
        $items[$id] = $this->fit(($items[$id] ?? 0) + $quantity, $variant);
        self::save($items);
    }

    /**
     * Nouvelle quantité d'une ligne ; 0 retire la ligne.
     * @throws ValidationException 422 (quantité) | HttpException 404 (ligne absente)
     */
    public function update(mixed $variantId, mixed $quantity): void
    {
        $id = self::parseVariantId($variantId);
        $quantity = self::parseQuantity($quantity, 0);

        $items = self::items();
        if (!isset($items[$id])) {
            throw HttpException::notFound('Item not in cart');
        }
        if ($quantity === 0) {
            unset($items[$id]);
            self::save($items);
            return;
        }
        $variant = $this->variants->findActiveWithPrice($id, $this->currency->current());
        if ($variant === null || $variant['stock_qty'] <= 0) {
            // get() retirera la ligne avec l'avertissement adapté
            $items[$id] = $quantity;
        } else {
            $items[$id] = $this->fit($quantity, $variant);
        }
        self::save($items);
    }

    /** Retire une ligne (sans erreur si elle n'y est plus : double clic). */
    public function remove(mixed $variantId): void
    {
        $id = self::parseVariantId($variantId);
        $items = self::items();
        unset($items[$id]);
        self::save($items);
    }

    /** Vide le panier (le code promo saisi reste, il sera revalidé). */
    public function clear(): void
    {
        if (Session::exists()) {
            Session::forget(self::SESSION_KEY);
        }
    }

    /** Saisie d'un code promo sur le sous-total courant. @throws ValidationException 422 | HttpException 429 */
    public function applyCoupon(mixed $code): void
    {
        $this->coupons->apply($code, $this->get()['subtotal'], self::today());
    }

    public function removeCoupon(): void
    {
        $this->coupons->remove();
    }

    /**
     * Récapitulatif complet pour l'API : lignes, code promo revalidé, remise répartie par ligne,
     * estimation de livraison, total. Montants : {"amount","currency","formatted"}.
     * Livraison estimée seulement si le client est connecté ET que la devise affichée est celle de son pays ;
     * sinon "calculée à la commande" et total hors livraison.
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $cart = $this->get();
        $currency = $cart['currency'];
        $subtotal = $cart['subtotal'];

        ['coupon' => $coupon, 'warning' => $warning] = $this->coupons->current($subtotal, self::today());
        if ($warning !== null) {
            $cart['warnings'][] = $warning;
        }
        $discount = $coupon['discount'] ?? 0;
        $shares = DiscountAllocator::allocate(array_column($cart['lines'], 'line_total'), $discount);
        $afterDiscount = $subtotal - $discount;

        $shipping = $this->estimateShipping($cart['item_count'], $currency, $afterDiscount);
        $fee = $shipping['status'] === 'estimated' ? $shipping['fee'] : 0;
        $total = $subtotal - $discount + $fee; // invariant

        $money = static fn (int $cents): array => CatalogService::money($cents, $currency);
        return [
            'currency' => $currency,
            'lines' => array_map(static fn (array $line, int $share): array => [
                'variant_id' => $line['variant_id'],
                'product_id' => $line['product_id'],
                'name' => $line['name'],
                'slug' => $line['slug'],
                'size' => $line['size'],
                'color' => $line['color'],
                'image_url' => $line['image_url'],
                'quantity' => $line['quantity'],
                'unit_price' => $money($line['unit_price']),
                'line_total' => $money($line['line_total']),
                'discount' => $money($share),
            ], $cart['lines'], $shares),
            'warnings' => $cart['warnings'],
            'item_count' => $cart['item_count'],
            'subtotal' => $money($subtotal),
            'coupon' => $coupon === null ? null : ['code' => $coupon['code'], 'percent' => self::percentLabel($coupon['percent'])],
            'discount' => $money($discount),
            'shipping' => [
                'status' => $shipping['status'], // estimated | at_checkout | none (panier vide)
                'country' => $shipping['country'] ?? null,
                'fee' => $shipping['status'] === 'estimated' ? $money($shipping['fee']) : null,
                'free' => $shipping['free'] ?? false,
                'remaining' => $shipping['status'] === 'estimated' ? $money($shipping['remaining']) : null,
            ],
            'total' => $money($total),
            'total_includes_shipping' => $shipping['status'] === 'estimated',
            'limits' => ['max_quantity' => self::MAX_QUANTITY, 'max_lines' => self::MAX_LINES],
        ];
    }

    /**
     * Quantité entière : entier JSON ou texte de chiffres ("2"). Refuse 1.5, "abc", true, hors bornes.
     * @throws ValidationException 422 sur "quantity"
     */
    public static function parseQuantity(mixed $value, int $min): int
    {
        $n = self::toInt($value);
        if ($n === null || $n < $min || $n > self::MAX_QUANTITY) {
            throw new ValidationException(['quantity' => "Quantity must be a whole number between {$min} and " . self::MAX_QUANTITY . '.']);
        }
        return $n;
    }

    /** @throws ValidationException 422 sur "variant_id" */
    public static function parseVariantId(mixed $value): int
    {
        $n = self::toInt($value);
        if ($n === null || $n < 1) {
            throw new ValidationException(['variant_id' => 'Please select a size and a colour.']);
        }
        return $n;
    }

    private static function toInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d{1,9}$/', trim($value))) {
            return (int) trim($value);
        }
        return null;
    }

    /** Quantité ramenée à MAX_QUANTITY puis au stock, avec un avertissement. */
    private function fit(int $wanted, array $variant): int
    {
        if ($wanted > self::MAX_QUANTITY) {
            $wanted = self::MAX_QUANTITY;
            $this->notices[] = 'You can buy up to ' . self::MAX_QUANTITY . ' of each item.';
        }
        if ($wanted > $variant['stock_qty']) {
            $wanted = $variant['stock_qty'];
            $this->notices[] = self::onlyLeft($variant);
        }
        return $wanted;
    }

    /** Seul endroit où le stock exact est montré : quand la quantité demandée le dépasse. */
    private static function onlyLeft(array $variant): string
    {
        return 'Only ' . $variant['stock_qty'] . ' left of ' . self::label($variant) . ': quantity updated.';
    }

    private static function label(array $variant): string
    {
        return "{$variant['name']} ({$variant['color']}, {$variant['size']})";
    }

    /**
     * Panier de la session, nettoyé (clés et quantités entières valides, MAX_LINES lignes).
     * @return array<int, int> variant_id => quantité
     */
    private static function items(): array
    {
        $raw = Session::get(self::SESSION_KEY, []);
        $items = [];
        foreach (is_array($raw) ? $raw : [] as $id => $quantity) {
            if (is_int($id) && $id > 0 && is_int($quantity) && $quantity > 0 && count($items) < self::MAX_LINES) {
                $items[$id] = min($quantity, self::MAX_QUANTITY);
            }
        }
        return $items;
    }

    /** @param array<int, int> $items */
    private static function save(array $items): void
    {
        if ($items === []) {
            Session::forget(self::SESSION_KEY);
            return;
        }
        Session::set(self::SESSION_KEY, $items);
    }

    /**
     * Estimation de livraison du récapitulatif.
     * @return array{status:string, country?:string, fee?:int, free?:bool, remaining?:int}
     */
    private function estimateShipping(int $itemCount, string $currency, int $afterDiscount): array
    {
        if ($itemCount === 0) {
            return ['status' => 'none'];
        }
        $user = Auth::user();
        $shipping = $this->shipping ?? new ShippingService();
        $iso = (string) ($user['country_iso'] ?? '');
        if ($user === null || ($user['currency_code'] ?? null) !== $currency || !$shipping->ships($iso)) {
            return ['status' => 'at_checkout'];
        }
        $quote = $shipping->quote($iso, $afterDiscount);
        if ($quote['currency'] !== $currency) {
            return ['status' => 'at_checkout']; // configuration incohérente : on n'estime pas
        }
        return ['status' => 'estimated'] + $quote;
    }

    /** "10.00" -> "10", "12.50" -> "12.5" (affichage seulement). */
    private static function percentLabel(string $percent): string
    {
        return str_contains($percent, '.') ? rtrim(rtrim($percent, '0'), '.') : $percent;
    }

    /** Date du jour dans le fuseau de l'application (config app.timezone). */
    private static function today(): string
    {
        return date('Y-m-d');
    }
}
