<?php

declare(strict_types=1);

/*
 * Tests unitaires des règles d'argent du panier, en PHP pur (sans Composer, sans base de données).
 * Usage : php tests/run.php   -> affiche le nombre de tests réussis ; code de sortie 1 en cas d'échec.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(dirname(__DIR__) . '/app');

use App\Core\Money;
use App\Core\ValidationException;
use App\Models\Coupon;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\CouponService;
use App\Services\DeviceDetector;
use App\Services\DiscountAllocator;
use App\Services\OrderService;
use App\Services\ReturnService;
use App\Services\ShippingService;

$passed = 0;
$failures = [];

/** Enregistre un test : $ok vrai = réussi. */
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failures;
    if ($ok) {
        $passed++;
        return;
    }
    $failures[] = $name . ($detail !== '' ? " ({$detail})" : '');
}

function same(string $name, mixed $expected, mixed $actual): void
{
    check($name, $expected === $actual, 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

function throws(string $name, string $class, callable $fn): void
{
    try {
        $fn();
        check($name, false, "no {$class} thrown");
    } catch (Throwable $e) {
        check($name, $e instanceof $class, 'got ' . $e::class);
    }
}

// ---------------------------------------------------------------- Money
foreach ([0, 1, 9, 10, 99, 100, 101, 4990, 5999, 6000, 123456789, -1, -4990] as $cents) {
    same("Money round-trip {$cents}", $cents, Money::toCents(Money::fromCents($cents)));
}
same('Money toCents "49.9"', 4990, Money::toCents('49.9'));
same('Money toCents "49"', 4900, Money::toCents('49'));
same('Money format EUR', '€4,990.00', Money::format(499000, 'EUR'));
same('Money format GBP', '£0.05', Money::format(5, 'GBP'));
same('Money format USD', '$79.99', Money::format(7999, 'USD'));
same('Money percent 10% of 4999 (half up)', 500, Money::percent(4999, '10.00'));
same('Money percent 12.5% of 1000', 125, Money::percent(1000, '12.50'));
throws('Money refuses 3 decimals', InvalidArgumentException::class, static fn () => Money::toCents('1.999'));

// ---------------------------------------------------------------- DiscountAllocator
same('Allocator 10% on [1999, 2999, 1]', [200, 300, 0], DiscountAllocator::allocate([1999, 2999, 1], Money::percent(4999, '10.00')));
same('Allocator 100% discount', [1999, 2999, 1], DiscountAllocator::allocate([1999, 2999, 1], 4999));
same('Allocator zero discount', [0, 0], DiscountAllocator::allocate([500, 700], 0));
same('Allocator keeps keys', ['a' => 1, 'b' => 2], DiscountAllocator::allocate(['a' => 100, 'b' => 200], 3));
same('Allocator empty cart', [], DiscountAllocator::allocate([], 0));
same('Allocator single line', [123], DiscountAllocator::allocate([5000], 123));
same('Allocator equal lines, remainder to first', [34, 33, 33], DiscountAllocator::allocate([1000, 1000, 1000], 100));
throws('Allocator refuses discount above total', InvalidArgumentException::class, static fn () => DiscountAllocator::allocate([100], 101));
throws('Allocator refuses negative discount', InvalidArgumentException::class, static fn () => DiscountAllocator::allocate([100], -1));

// Propriétés sur des paniers variés (pseudo-aléatoire reproductible)
mt_srand(42);
$sumOk = true;
$capOk = true;
for ($run = 0; $run < 500; $run++) {
    $lines = [];
    for ($i = 0, $n = mt_rand(1, 20); $i < $n; $i++) {
        $lines[] = mt_rand(0, 3) === 0 ? mt_rand(1, 9) : mt_rand(1, 10) * mt_rand(99, 29999);
    }
    $total = array_sum($lines);
    $discount = Money::percent($total, (string) mt_rand(1, 100) . '.' . str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT));
    $discount = min($discount, $total);
    $shares = DiscountAllocator::allocate($lines, $discount);
    $sumOk = $sumOk && array_sum($shares) === $discount;
    foreach ($shares as $k => $share) {
        $capOk = $capOk && $share >= 0 && $share <= $lines[$k];
    }
}
check('Allocator sum equals discount (500 carts)', $sumOk);
check('Allocator no line above its total (500 carts)', $capOk);

// ---------------------------------------------------------------- CouponService
$coupon = static fn (array $over = []): array => $over + [
    'id' => 1, 'code' => 'TEST', 'discount_percent' => '10.00', 'start_date' => null, 'end_date' => null,
    'max_uses' => null, 'times_used' => 0, 'utm_campaign' => null, 'is_active' => true,
];
$reason = static fn (?array $c, string $date = '2026-12-13', int $subtotal = 10000): ?string => CouponService::evaluate($c, $subtotal, $date)['reason'];

same('Coupon null dates and unlimited: valid', null, $reason($coupon()));
same('Coupon 10% of 59.99', 600, CouponService::evaluate($coupon(), 5999, '2026-12-13')['discount']);
same('Coupon 100% never above subtotal', 5999, CouponService::evaluate($coupon(['discount_percent' => '100.00']), 5999, '2026-12-13')['discount']);
same('Coupon unknown', 'unknown', $reason(null));
same('Coupon inactive', 'inactive', $reason($coupon(['is_active' => false])));
same('Coupon expired', 'expired', $reason($coupon(['end_date' => '2026-12-12'])));
same('Coupon not yet active', 'not_started', $reason($coupon(['start_date' => '2026-12-14'])));
same('Coupon max_uses reached', 'exhausted', $reason($coupon(['max_uses' => 5, 'times_used' => 5])));
same('Coupon max_uses not reached', null, $reason($coupon(['max_uses' => 5, 'times_used' => 4])));
same('Coupon only start date, after it', null, $reason($coupon(['start_date' => '2026-01-01'])));
same('Coupon only end date, before it', null, $reason($coupon(['end_date' => '2027-01-01'])));
same('Coupon inactive wins over dates', 'inactive', $reason($coupon(['is_active' => false, 'end_date' => '2020-01-01'])));

// AW26LAUNCH : du 2026-10-02 au 2026-10-16, bornes incluses
$aw26 = $coupon(['code' => 'AW26LAUNCH', 'discount_percent' => '20.00', 'start_date' => '2026-10-02', 'end_date' => '2026-10-16']);
same('AW26LAUNCH refused 2026-10-01', 'not_started', $reason($aw26, '2026-10-01'));
same('AW26LAUNCH valid 2026-10-02', null, $reason($aw26, '2026-10-02'));
same('AW26LAUNCH valid 2026-10-16', null, $reason($aw26, '2026-10-16'));
same('AW26LAUNCH refused 2026-10-17', 'expired', $reason($aw26, '2026-10-17'));
same('AW26LAUNCH 20% of 79.00', 1580, CouponService::evaluate($aw26, 7900, '2026-10-10')['discount']);

same('Coupon code normalised', 'WELCOME10', Coupon::normalizeCode(" wel come\t10 "));

// ---------------------------------------------------------------- ShippingService
$config = require dirname(__DIR__) . '/config/config.example.php';
$shipping = new ShippingService($config['shipping']);
$expected = [
    'FR' => ['EUR', 490, 6000], 'DE' => ['EUR', 590, 6000], 'ES' => ['EUR', 590, 6000],
    'GB' => ['GBP', 499, 5500], 'US' => ['USD', 799, 7000],
];
foreach ($expected as $iso => [$currency, $fee, $threshold]) {
    $below = $shipping->quote($iso, $threshold - 1);
    $at = $shipping->quote($iso, $threshold);
    same("Shipping {$iso} currency", $currency, $below['currency']);
    same("Shipping {$iso} just below threshold", $fee, $below['fee']);
    same("Shipping {$iso} remaining 1 cent", 1, $below['remaining']);
    same("Shipping {$iso} free at threshold", 0, $at['fee']);
    check("Shipping {$iso} free flag", $at['free'] && !$below['free']);
}
same('Shipping FR 59.99 -> 4.90', 490, $shipping->quote('FR', 5999)['fee']);
same('Shipping FR 60.00 -> 0', 0, $shipping->quote('FR', 6000)['fee']);
same('Shipping FR remaining from 20.00', 4000, $shipping->quote('fr', 2000)['remaining']);
check('Shipping unknown country', !$shipping->ships('JP'));
throws('Shipping quote unknown country', InvalidArgumentException::class, static fn () => $shipping->quote('JP', 100));
throws('Shipping without config', RuntimeException::class, static fn () => new ShippingService(['rates' => []]));

// ---------------------------------------------------------------- Quantités du panier
same('Quantity "3"', 3, CartService::parseQuantity('3', 1));
same('Quantity 10', 10, CartService::parseQuantity(10, 1));
same('Quantity 0 allowed for update', 0, CartService::parseQuantity(0, 0));
foreach (['0 on add' => [0, 1], '11' => [11, 1], '-1' => [-1, 0], '1.5' => [1.5, 1], '"1.5"' => ['1.5', 1], '"abc"' => ['abc', 1], 'true' => [true, 1], 'null' => [null, 1], 'array' => [[2], 1]] as $label => [$value, $min]) {
    throws("Quantity {$label} refused", ValidationException::class, static fn () => CartService::parseQuantity($value, $min));
}
throws('Variant id "abc" refused', ValidationException::class, static fn () => CartService::parseVariantId('abc'));

// ---------------------------------------------------------------- Commande : appareil, attribution UTM, numéro
$agents = [
    'desktop' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
                  'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15', ''],
    'mobile' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148',
                 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36'],
    'tablet' => ['Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148',
                 'Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 Chrome/120 Safari/537.36'],
];
foreach ($agents as $device => $list) {
    foreach ($list as $i => $ua) {
        same("Device {$device} #{$i}", $device, DeviceDetector::detect($ua));
    }
}
$visit = ['source' => 'tiktok', 'medium' => 'paid_social', 'campaign' => 'aw26_launch'];
same('Attribution: last visit wins', $visit, CheckoutService::attribution($visit, 'other_campaign'));
same('Attribution: coupon campaign without UTM', ['source' => 'coupon', 'medium' => 'promo_code', 'campaign' => 'aw26_launch'], CheckoutService::attribution(null, 'aw26_launch'));
same('Attribution: empty visit uses coupon', 'coupon', CheckoutService::attribution(['source' => null, 'medium' => null, 'campaign' => null], 'x')['source']);
same('Attribution: nothing', ['source' => null, 'medium' => null, 'campaign' => null], CheckoutService::attribution(null, null));
same('Order number', 'ULT-000123', OrderService::number(123));
same('Order number above 6 digits', 'ULT-1234567', OrderService::number(1234567));

// ---------------------------------------------------------------- Retours : remboursement (centimes, sans flottant)
// computeRefund(net, quantité de la ligne, quantité demandée, déjà remboursé, déjà retourné)
$net = 2 * 4999 - 101; // 2 articles à 49,99 avec une remise de 1,01 : net impair 98,97
same('Refund 1 of 2, discount 1.01', 4948, ReturnService::computeRefund($net, 2, 1, 0, 0));
same('Refund of the last unit completes the net', 4949, ReturnService::computeRefund($net, 2, 1, 4948, 1));
same('Two single returns = exact net', $net, 4948 + ReturnService::computeRefund($net, 2, 1, 4948, 1));
same('Refund 2 of 2 at once = net', $net, ReturnService::computeRefund($net, 2, 2, 0, 0));
same('Partial 1 of 3 (net 99.99)', 3333, ReturnService::computeRefund(9999, 3, 1, 0, 0));
same('Then the rest 2 of 3', 6666, ReturnService::computeRefund(9999, 3, 2, 3333, 1));
same('Partial 2 of 5 (net 10.01)', 400, ReturnService::computeRefund(1001, 5, 2, 0, 0));
same('Rest 3 of 5 after 2', 601, ReturnService::computeRefund(1001, 5, 3, 400, 2));
same('No discount: 1 of 2', 2500, ReturnService::computeRefund(5000, 2, 1, 0, 0));
same('No discount: rest', 2500, ReturnService::computeRefund(5000, 2, 1, 2500, 1));
same('Single unit line', 1999, ReturnService::computeRefund(1999, 1, 1, 0, 0));
same('Free line (net 0)', 0, ReturnService::computeRefund(0, 3, 1, 0, 0));
throws('Return above the line quantity', InvalidArgumentException::class, static fn () => ReturnService::computeRefund(5000, 2, 3, 0, 0));
throws('Second return cannot exceed the remaining quantity', InvalidArgumentException::class, static fn () => ReturnService::computeRefund($net, 2, 2, 4948, 1));
throws('Nothing left to return', InvalidArgumentException::class, static fn () => ReturnService::computeRefund($net, 2, 1, $net, 2));
throws('Quantity 0 refused', InvalidArgumentException::class, static fn () => ReturnService::computeRefund(5000, 2, 0, 0, 0));
// Toute suite de retours d'une unité : chaque remboursement >= 0 et la somme finale = net exactement
$exact = true;
foreach ([1, 2, 3, 4, 5, 6, 7] as $q) {
    foreach ([0, 1, 7, 9897, 10001, 123457] as $n) {
        $sum = 0;
        for ($k = 0; $k < $q; $k++) {
            $r = ReturnService::computeRefund($n, $q, 1, $sum, $k);
            $exact = $exact && $r >= 0 && $sum + $r <= $n;
            $sum += $r;
        }
        $exact = $exact && $sum === $n;
    }
}
check('Unit-by-unit refunds always sum to the net', $exact);

// ---------------------------------------------------------------- Retours : fenêtre de 30 jours (maintenant en paramètre)
$utc = new DateTimeZone('UTC');
$delivered = '2026-11-13 10:00:00';
$at = static fn (string $d): DateTimeImmutable => new DateTimeImmutable($d, $utc);
same('Deadline = delivered + 30 days', '2026-12-13T10:00:00Z', App\Core\Clock::isoOf(ReturnService::deadline($delivered, 30)));
check('Window open on day 29', ReturnService::withinWindow($delivered, $at('2026-12-12 10:00:00'), 30));
check('Window open at the exact 30-day limit', ReturnService::withinWindow($delivered, $at('2026-12-13 10:00:00'), 30));
check('Window closed 1 second after the limit', !ReturnService::withinWindow($delivered, $at('2026-12-13 10:00:01'), 30));
check('Window closed on day 31', !ReturnService::withinWindow($delivered, $at('2026-12-14 10:00:00'), 30));
$e = ReturnService::lineEligibility('delivered', $delivered, 2, 0, $at('2026-12-13 10:00:00'), 30);
same('Eligible at the limit: 2 returnable', [true, 2], [$e['eligible'], $e['returnable_quantity']]);
$e = ReturnService::lineEligibility('delivered', $delivered, 2, 0, $at('2026-12-13 10:00:01'), 30);
same('Not eligible after the limit', [false, 0, '2026-12-13T10:00:00Z'], [$e['eligible'], $e['returnable_quantity'], $e['deadline']]);
$e = ReturnService::lineEligibility('delivered', $delivered, 2, 1, $at('2026-11-20 00:00:00'), 30);
same('Remaining quantity after a first return', 1, $e['returnable_quantity']);
$e = ReturnService::lineEligibility('delivered', $delivered, 2, 2, $at('2026-11-20 00:00:00'), 30);
same('Nothing left after two returns', [false, 0], [$e['eligible'], $e['returnable_quantity']]);
foreach (['pending', 'paid', 'shipped', 'cancelled'] as $status) {
    check("Not eligible when order is {$status}", !ReturnService::lineEligibility($status, null, 2, 0, $at('2026-11-20 00:00:00'), 30)['eligible']);
}
check('Not eligible without a delivery date', !ReturnService::lineEligibility('delivered', null, 2, 0, $at('2026-11-20 00:00:00'), 30)['eligible']);
same('Page "abc" -> 1', 1, ReturnService::page('abc'));
same('Page "3" -> 3', 3, ReturnService::page('3'));

// ---------------------------------------------------------------- Résultat
$total = $passed + count($failures);
foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL  {$failure}" . PHP_EOL);
}
echo "{$passed}/{$total} tests passed" . PHP_EOL;
exit($failures === [] ? 0 : 1);
