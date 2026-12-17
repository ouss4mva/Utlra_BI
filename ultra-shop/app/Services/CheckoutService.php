<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Geo;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use RuntimeException;

/**
 * Passage de commande. Ne lit jamais la session : tout arrive en paramètres explicites
 * (client, lignes du panier, code promo, adresse, moyen de paiement, UTM, appareil), ce qui permet
 * de l'appeler depuis un script en ligne de commande.
 *
 * Règle de devise : la commande est dans la devise du PAYS DE LIVRAISON (countries.currency_code),
 * quelle que soit la devise affichée dans le panier ; tous les prix sont relus dans cette devise.
 * Montants en centimes. Invariant : total = Σ(quantité × prix unitaire − remise de la ligne) + frais de port.
 */
final class CheckoutService
{
    public function __construct(
        private readonly ProductVariant $variants = new ProductVariant(),
        private readonly Coupon $coupons = new Coupon(),
        private readonly Geo $geo = new Geo(),
        private readonly Currency $currencies = new Currency(),
        private readonly Order $orders = new Order(),
        private readonly OrderItem $orderItems = new OrderItem(),
        private readonly Payment $payments = new Payment(),
        private readonly ?ShippingService $shipping = null,
        private readonly ?Database $db = null,
        private readonly ?bool $paypalEnabled = null, // null : selon config/config.php (les tests passent la leur)
    ) {
    }

    /** Moyens de paiement possibles dans cette devise (PayPal n'accepte pas le MAD). @return list<string> */
    public function paymentMethods(string $currency): array
    {
        return Payment::methodsFor($currency, $this->paypalEnabled ?? (new PayPalGateway())->enabled());
    }

    /**
     * Estimation en lecture seule, dans la devise du pays de livraison. Aucune écriture.
     * Les problèmes (article indisponible, sans prix, stock insuffisant, code expiré) sont listés dans "problems".
     * @param array<int, int> $items variant_id => quantité
     * @return array<string, mixed> montants en centimes (voir present() pour l'API)
     * @throws ValidationException 422 pays inconnu
     */
    public function quote(array $items, string $iso, ?string $couponCode, string $date): array
    {
        $items = self::normalizeItems($items);
        $country = $this->geo->findCountryByIso($iso);
        if ($country === null) {
            throw new ValidationException(['country' => 'Unknown country.']);
        }
        $currency = $country['currency_code'];
        $rate = $this->rate($currency);

        $variants = $items === [] ? [] : $this->variants->findActiveByIds(array_keys($items), $currency);
        $problems = $items === [] ? ['Your cart is empty.'] : [];
        $missing = array_diff(array_keys($items), array_keys($variants));
        $labels = $missing === [] ? [] : $this->variants->labels(array_values($missing));

        $lines = [];
        foreach ($items as $id => $quantity) {
            $v = $variants[$id] ?? null;
            if ($v === null) {
                $problems[] = ($labels[$id] ?? 'An item') . ' is no longer available.';
                continue;
            }
            if ($v['price'] === null) {
                $problems[] = self::label($v) . " is not sold in {$currency}.";
                continue;
            }
            if ($v['stock_qty'] < $quantity) {
                $problems[] = self::stockMessage($v, $v['stock_qty']);
            }
            $lines[] = self::line($v, $quantity);
        }
        $subtotal = array_sum(array_column($lines, 'line_total'));

        $coupon = null;
        if ($couponCode !== null && $couponCode !== '') {
            $row = $this->coupons->findByCode($couponCode);
            $result = CouponService::evaluate($row, $subtotal, $date);
            if ($result['valid']) {
                $coupon = self::couponInfo($row, $result['discount']);
            } else {
                $problems[] = 'The code ' . Coupon::normalizeCode($couponCode) . ' is no longer valid.';
            }
        }

        return $this->totals($country, $currency, $rate, $lines, $coupon) + ['problems' => $problems];
    }

    /**
     * Crée la commande dans UNE transaction : verrous, revalidation, insertions, décrément du stock, contrôle.
     * @param array{customer_id:int, items:array<int,int>, coupon_code:?string, country:string, city_id:mixed,
     *              address:mixed, postal_code:mixed, payment_method:mixed, expected_total:mixed,
     *              expected_currency?:?string, utm:?array, device:string, date?:string} $p
     * @return array{order_id:int, currency:string, total:int, payment_method:string}
     * @throws ValidationException 422 (données), 409 (stock, prix changés, code épuisé)
     */
    public function placeOrder(array $p): array
    {
        $data = $this->validate($p);
        $items = $data['items'];
        $currency = $data['currency'];
        $date = $p['date'] ?? date('Y-m-d');

        return $this->db()->transaction(function () use ($data, $items, $currency, $p, $date): array {
            // b. Verrous sur les variantes, ordre croissant de variant_id (lockForUpdate trie)
            $locked = $this->variants->lockForUpdate(array_keys($items));
            $info = $this->variants->findActiveByIds(array_keys($items), $currency);
            $lines = [];
            foreach ($items as $id => $quantity) {
                $row = $locked[$id] ?? null;
                $v = $info[$id] ?? null;
                if ($row === null || !$row['is_active'] || $v === null) {
                    $label = $this->variants->labels([$id])[$id] ?? 'An item in your cart';
                    throw self::conflict('cart', "{$label} is no longer available.", 'Item unavailable');
                }
                if ($v['price'] === null) {
                    throw self::conflict('cart', self::label($v) . " is not sold in {$currency}.", 'Item unavailable');
                }
                if ($row['stock_qty'] < $quantity) {
                    throw self::conflict('cart', self::stockMessage($v, $row['stock_qty']), 'Out of stock');
                }
                $lines[] = self::line($v, $quantity);
            }
            $subtotal = array_sum(array_column($lines, 'line_total'));

            // c. Code promo revalidé sous verrou (max_uses)
            $coupon = null;
            if ($data['coupon_code'] !== null) {
                $found = $this->coupons->findByCode($data['coupon_code']);
                $row = $found === null ? null : $this->coupons->lockById($found['id']);
                $result = CouponService::evaluate($row, $subtotal, $date);
                if (!$result['valid']) {
                    throw self::conflict('coupon', 'The code ' . $data['coupon_code'] . ' is no longer valid. Please review your order.', 'Invalid code');
                }
                $coupon = self::couponInfo($row, $result['discount']);
            }

            // d. Remise répartie, frais, total ; comparaison avec le montant affiché au client
            $quote = $this->totals($data['country'], $currency, $data['rate'], $lines, $coupon);
            if ($quote['total'] !== $data['expected_total'] || ($data['expected_currency'] !== null && $data['expected_currency'] !== $currency)) {
                throw self::conflict('expected_total', 'Prices have changed. Please review your order and confirm again.', 'Prices have changed');
            }

            // e. Commande, lignes, paiement
            $utm = self::attribution($p['utm'] ?? null, $coupon['utm_campaign'] ?? null);
            $orderId = $this->orders->create([
                'customer_id' => $data['customer_id'],
                'coupon_id' => $coupon['id'] ?? null,
                'ship_city_id' => $data['city_id'],
                'currency_code' => $currency,
                'fx_rate_to_eur' => $data['rate'],
                'device' => in_array($p['device'] ?? '', ['desktop', 'mobile', 'tablet'], true) ? $p['device'] : 'desktop',
                'utm_source' => $utm['source'],
                'utm_medium' => $utm['medium'],
                'utm_campaign' => $utm['campaign'],
                'ship_address' => $data['address'],
                'ship_postal_code' => $data['postal_code'],
                'shipping_fee' => $quote['shipping']['fee'],
                'total_amount' => $quote['total'],
            ]);
            $this->orderItems->createMany($orderId, array_map(static fn (array $l): array => [
                'variant_id' => $l['variant_id'],
                'quantity' => $l['quantity'],
                'unit_price' => $l['unit_price'],
                'discount_amount' => $l['discount'],
                'unit_cost_eur' => $l['unit_cost_eur'],
            ], $quote['lines']));
            $this->payments->create($orderId, $data['payment_method'], $quote['total']);

            // f. Stock (UPDATE conditionnel, même ordre que les verrous) et utilisation du code
            foreach ($items as $id => $quantity) {
                if (!$this->variants->decrementStock($id, $quantity)) {
                    throw new RuntimeException("Stock update failed for variant {$id}");
                }
            }
            if ($coupon !== null && !$this->coupons->incrementUsed($coupon['id'])) {
                throw self::conflict('coupon', 'The code ' . $coupon['code'] . ' has reached its usage limit.', 'Invalid code');
            }

            // g. Invariant recalculé depuis les lignes enregistrées
            $net = $this->orderItems->netTotalForOrder($orderId);
            if ($net + $quote['shipping']['fee'] !== $quote['total']) {
                Logger::error('Order total invariant failed', [
                    'order_id' => $orderId, 'lines' => $net, 'shipping' => $quote['shipping']['fee'], 'total' => $quote['total'],
                ]);
                throw new RuntimeException('Order total invariant failed');
            }

            return [
                'order_id' => $orderId,
                'currency' => $currency,
                'total' => $quote['total'],
                'payment_method' => $data['payment_method'],
            ];
        });
    }

    /**
     * Attribution marketing de la commande :
     *  1. UTM de la dernière visite (Utm::last()) s'il y en a ;
     *  2. sinon, si le code promo appliqué porte une campagne : source "coupon", medium "promo_code", campagne du code ;
     *  3. sinon rien (NULL).
     * @param array{source:?string, medium:?string, campaign:?string}|null $lastVisit
     * @return array{source:?string, medium:?string, campaign:?string}
     */
    public static function attribution(?array $lastVisit, ?string $couponCampaign): array
    {
        if ($lastVisit !== null && array_filter([$lastVisit['source'] ?? null, $lastVisit['medium'] ?? null, $lastVisit['campaign'] ?? null]) !== []) {
            return ['source' => $lastVisit['source'] ?? null, 'medium' => $lastVisit['medium'] ?? null, 'campaign' => $lastVisit['campaign'] ?? null];
        }
        if ($couponCampaign !== null && $couponCampaign !== '') {
            return ['source' => 'coupon', 'medium' => 'promo_code', 'campaign' => $couponCampaign];
        }
        return ['source' => null, 'medium' => null, 'campaign' => null];
    }

    /** Estimation prête pour l'API : montants {"amount","currency","formatted"}. */
    public static function present(array $quote): array
    {
        $money = static fn (int $cents): array => CatalogService::money($cents, $quote['currency']);
        return [
            'country' => $quote['country'],
            'country_name' => $quote['country_name'],
            'currency' => $quote['currency'],
            'fx_rate_to_eur' => $quote['fx_rate_to_eur'],
            'lines' => array_map(static fn (array $l): array => [
                'variant_id' => $l['variant_id'],
                'name' => $l['name'],
                'slug' => $l['slug'],
                'size' => $l['size'],
                'color' => $l['color'],
                'image_url' => $l['image_url'],
                'quantity' => $l['quantity'],
                'unit_price' => $money($l['unit_price']),
                'line_total' => $money($l['line_total']),
                'discount' => $money($l['discount']),
            ], $quote['lines']),
            'subtotal' => $money($quote['subtotal']),
            'coupon' => $quote['coupon'] === null ? null : ['code' => $quote['coupon']['code'], 'percent' => $quote['coupon']['percent']],
            'discount' => $money($quote['discount']),
            'shipping' => [
                'fee' => $money($quote['shipping']['fee']),
                'free' => $quote['shipping']['free'],
                'remaining' => $money($quote['shipping']['remaining']),
            ],
            'total' => $money($quote['total']),
            'payment_methods' => $quote['payment_methods'],
            'problems' => $quote['problems'] ?? [],
        ];
    }

    /** Sous-total, remise répartie (DiscountAllocator), frais (ShippingService), total. */
    private function totals(array $country, string $currency, string $rate, array $lines, ?array $coupon): array
    {
        $subtotal = array_sum(array_column($lines, 'line_total'));
        $discount = $coupon['discount'] ?? 0;
        $shares = DiscountAllocator::allocate(array_column($lines, 'line_total'), $discount);
        foreach ($lines as $i => $line) {
            $lines[$i]['discount'] = $shares[$i];
        }
        $shippingService = $this->shipping ?? new ShippingService();
        if (!$shippingService->ships($country['iso_code'])) {
            // Pays en base mais sans frais de port dans config/config.php (ex. config locale pas encore mise à jour)
            throw new ValidationException(['country' => "We do not deliver to {$country['name']} yet."]);
        }
        $shipping = $shippingService->quote($country['iso_code'], $subtotal - $discount);
        if ($shipping['currency'] !== $currency) {
            throw new RuntimeException("Shipping settings for {$country['iso_code']} are not in {$currency}.");
        }
        return [
            'country' => $country['iso_code'],
            'country_name' => $country['name'],
            'currency' => $currency,
            'fx_rate_to_eur' => $rate,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'coupon' => $coupon,
            'discount' => $discount,
            'shipping' => $shipping,
            'total' => $subtotal - $discount + $shipping['fee'],
            'payment_methods' => $this->paymentMethods($currency),
        ];
    }

    /**
     * a. Validation des données ; la ville doit appartenir au pays.
     * @return array<string, mixed>
     */
    private function validate(array $p): array
    {
        $v = Validator::make($p, [
            'address' => 'required|string|max:255',
            'postal_code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 -]*$/'],
            'country' => 'required|regex:/^[A-Za-z]{2}$/',
            'city_id' => 'required|int|min:1',
            'payment_method' => 'required|in:' . implode(',', Payment::METHODS),
            'expected_total' => 'required|int|min:0',
        ]);
        $fields = $v->firstErrors();
        $data = $v->validated();

        $currency = null;
        if (!isset($fields['country'])) {
            $currency = $this->geo->countryCurrency((string) $data['country']);
            if ($currency === null) {
                $fields['country'] = 'Unknown country.';
            }
        }
        if ($currency !== null && !isset($fields['payment_method'])
            && !in_array((string) $data['payment_method'], $this->paymentMethods($currency), true)) {
            $fields['payment_method'] = "This payment method is not available for payments in {$currency}.";
        }
        if (!isset($fields['country']) && !isset($fields['city_id'])
            && !$this->geo->cityBelongsToCountry((int) $data['city_id'], (string) $data['country'])) {
            $fields['city_id'] = 'This city is not in the selected country.';
        }
        $items = self::normalizeItems(is_array($p['items'] ?? null) ? $p['items'] : []);
        if ($items === []) {
            $fields['cart'] = 'Your cart is empty.';
        }
        if (!is_int($p['customer_id'] ?? null) || $p['customer_id'] < 1) {
            throw new RuntimeException('placeOrder needs a customer_id.');
        }
        if ($fields !== []) {
            throw new ValidationException($fields);
        }

        $country = $this->geo->findCountryByIso((string) $data['country']);
        $code = is_string($p['coupon_code'] ?? null) ? Coupon::normalizeCode($p['coupon_code']) : '';
        $expectedCurrency = $p['expected_currency'] ?? null;
        return [
            'customer_id' => $p['customer_id'],
            'items' => $items,
            'coupon_code' => $code === '' ? null : $code,
            'country' => $country,
            'currency' => $currency,
            'rate' => $this->rate((string) $currency),
            'city_id' => (int) $data['city_id'],
            'address' => (string) $data['address'],
            'postal_code' => strtoupper((string) $data['postal_code']),
            'payment_method' => (string) $data['payment_method'],
            'expected_total' => (int) $data['expected_total'],
            'expected_currency' => is_string($expectedCurrency) && $expectedCurrency !== '' ? strtoupper($expectedCurrency) : null,
        ];
    }

    private function rate(string $currency): string
    {
        return $this->currencies->rate($currency) ?? throw new RuntimeException("No exchange rate for {$currency}.");
    }

    private function db(): Database
    {
        return $this->db ?? Database::instance();
    }

    /** [variant_id => quantité] entiers > 0, triés par variant_id (ordre des verrous). @return array<int, int> */
    private static function normalizeItems(array $items): array
    {
        $clean = [];
        foreach ($items as $id => $quantity) {
            if (is_int($id) && $id > 0 && is_int($quantity) && $quantity > 0) {
                $clean[$id] = $quantity;
            }
        }
        ksort($clean);
        return $clean;
    }

    private static function line(array $v, int $quantity): array
    {
        return [
            'variant_id' => $v['id'],
            'product_id' => $v['product_id'],
            'name' => $v['name'],
            'slug' => $v['slug'],
            'size' => $v['size'],
            'color' => $v['color'],
            'image_url' => $v['image_url'],
            'quantity' => $quantity,
            'unit_price' => $v['price'],
            'unit_cost_eur' => $v['unit_cost_eur'],
            'line_total' => $v['price'] * $quantity,
        ];
    }

    private static function couponInfo(array $row, int $discount): array
    {
        $percent = $row['discount_percent'];
        return [
            'id' => $row['id'],
            'code' => $row['code'],
            'percent' => str_contains($percent, '.') ? rtrim(rtrim($percent, '0'), '.') : $percent,
            'utm_campaign' => $row['utm_campaign'],
            'discount' => $discount,
        ];
    }

    private static function label(array $v): string
    {
        return "{$v['name']} ({$v['color']}, {$v['size']})";
    }

    private static function stockMessage(array $v, int $stock): string
    {
        return $stock <= 0
            ? self::label($v) . ' is out of stock.'
            : 'Not enough stock for ' . self::label($v) . ": only {$stock} left.";
    }

    private static function conflict(string $field, string $message, string $error): ValidationException
    {
        return new ValidationException([$field => $message], $error, 409);
    }
}
