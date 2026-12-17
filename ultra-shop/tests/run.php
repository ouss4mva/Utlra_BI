<?php

declare(strict_types=1);

/*
 * Tests unitaires des règles métier pures (argent, panier, retours, machines d'état, validateurs admin),
 * en PHP pur (sans Composer, sans base de données).
 * Usage : php tests/run.php   -> affiche le nombre de tests réussis ; code de sortie 1 en cas d'échec.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(dirname(__DIR__) . '/app');

use App\Core\Money;
use App\Core\Slug;
use App\Core\ValidationException;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Review;
use App\Services\AdminCatalogService;
use App\Services\AdminOrderService;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\CollectionAdminService;
use App\Services\CouponAdminService;
use App\Services\CouponService;
use App\Services\DeviceDetector;
use App\Services\DiscountAllocator;
use App\Services\OrderService;
use App\Services\OrderStateMachine;
use App\Services\ReturnService;
use App\Services\ReturnStateMachine;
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
    'GB' => ['GBP', 499, 5500], 'US' => ['USD', 799, 7000], 'MA' => ['MAD', 4900, 65000],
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
same('Shipping: free-delivery thresholds by currency', ['EUR' => 6000, 'GBP' => 5500, 'USD' => 7000, 'MAD' => 65000], $shipping->freeFrom());
same('Shipping MA 649.99 MAD -> 49.00 MAD', 4900, $shipping->quote('MA', 64999)['fee']);

// ---------------------------------------------------------------- Moyens de paiement par devise
same('Payment methods: EUR, all', Payment::METHODS, Payment::methodsFor('EUR', true));
same('Payment methods: MAD simulated, no PayPal', ['card', 'bank_transfer', 'cash_on_delivery'], Payment::methodsFor('MAD', false));
same('Payment methods: MAD with PayPal, no card nor PayPal', ['bank_transfer', 'cash_on_delivery'], Payment::methodsFor('mad', true));
same('Payment methods: USD with PayPal, all', Payment::METHODS, Payment::methodsFor('USD', true));
same('Shipping: invalid thresholds ignored', ['EUR' => 100], (new ShippingService(['rates' => [], 'free_from' => ['eur' => 100, 'GBP' => 0, 'USD' => '7000']]))->freeFrom());

// ---------------------------------------------------------------- Synthèse des avis
$dist = static fn (array $s): array => array_map(static fn (array $d): int => $d['count'], $s['distribution']);
same('Reviews: no review', ['average' => null, 'count' => 0, 'distribution' => [5, 4, 3, 2, 1]], (static function () {
    $s = Review::summarize([]);
    return ['average' => $s['average'], 'count' => $s['count'], 'distribution' => array_column($s['distribution'], 'rating')];
})());
same('Reviews: distribution 5 to 1, missing ratings at 0', [2, 0, 1, 0, 0], $dist(Review::summarize([['rating' => '5', 'n' => '2'], ['rating' => '3', 'n' => '1']])));
same('Reviews: average rounded to 0.1', 4.3, Review::summarize([['rating' => 5, 'n' => 2], ['rating' => 3, 'n' => 1]])['average']);
same('Reviews: count is the sum', 3, Review::summarize([['rating' => 5, 'n' => 2], ['rating' => 3, 'n' => 1]])['count']);
same('Reviews: out-of-range ratings ignored', [0, 0, 0, 0, 1], $dist(Review::summarize([['rating' => 1, 'n' => 1], ['rating' => 6, 'n' => 4], ['rating' => 0, 'n' => 2]])));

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

// ---------------------------------------------------------------- OrderStateMachine (exhaustif)
$statuses = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];
$expected = [ // statut => action => arrivée (absente = refusée)
    'pending' => ['mark_paid' => 'paid', 'cancel' => 'cancelled'],
    'paid' => ['ship' => 'shipped', 'cancel' => 'cancelled'],
    'shipped' => ['deliver' => 'delivered'],
    'delivered' => [],
    'cancelled' => [],
];
foreach ($statuses as $status) {
    foreach (OrderStateMachine::ACTIONS as $action) {
        same("Order {$status} --{$action}--> " . ($expected[$status][$action] ?? 'refused'), $expected[$status][$action] ?? null, OrderStateMachine::target($status, $action));
    }
}
$transfer = ['method' => 'bank_transfer', 'status' => 'pending'];
$cod = ['method' => 'cash_on_delivery', 'status' => 'pending'];
check('mark_paid: bank transfer pending', OrderStateMachine::can('pending', $transfer, 'mark_paid'));
check('mark_paid: cash on delivery pending', OrderStateMachine::can('pending', $cod, 'mark_paid'));
foreach (['card', 'paypal'] as $method) {
    check("mark_paid refused for {$method}", !OrderStateMachine::can('pending', ['method' => $method, 'status' => 'pending'], 'mark_paid'));
    check("cancel allowed for pending {$method}", OrderStateMachine::can('pending', ['method' => $method, 'status' => 'pending'], 'cancel'));
}
check('mark_paid refused when payment already paid', !OrderStateMachine::can('pending', ['method' => 'bank_transfer', 'status' => 'paid'], 'mark_paid'));
check('mark_paid refused without payment', !OrderStateMachine::can('pending', null, 'mark_paid'));
check('Cancel refused after shipped', !OrderStateMachine::can('shipped', $transfer, 'cancel'));
check('Cancel refused after delivered', !OrderStateMachine::can('delivered', $transfer, 'cancel'));
check('Deliver refused without ship (paid)', !OrderStateMachine::can('paid', ['method' => 'card', 'status' => 'paid'], 'deliver'));
check('Deliver refused from pending', !OrderStateMachine::can('pending', $transfer, 'deliver'));
check('Ship refused from pending (not paid)', !OrderStateMachine::can('pending', $cod, 'ship'));
check('Ship refused twice (shipped)', !OrderStateMachine::can('shipped', $transfer, 'ship'));
check('mark_paid refused twice (paid)', !OrderStateMachine::can('paid', ['method' => 'bank_transfer', 'status' => 'paid'], 'mark_paid'));
check('Unknown action refused', !OrderStateMachine::can('pending', $transfer, 'refund'));
same('Allowed actions: pending transfer', ['mark_paid', 'cancel'], OrderStateMachine::allowedActions('pending', $transfer));
same('Allowed actions: pending card', ['cancel'], OrderStateMachine::allowedActions('pending', ['method' => 'card', 'status' => 'pending']));
same('Allowed actions: paid', ['ship', 'cancel'], OrderStateMachine::allowedActions('paid', ['method' => 'card', 'status' => 'paid']));
same('Allowed actions: shipped', ['deliver'], OrderStateMachine::allowedActions('shipped', ['method' => 'card', 'status' => 'paid']));
same('Allowed actions: delivered', [], OrderStateMachine::allowedActions('delivered', ['method' => 'card', 'status' => 'paid']));
same('Allowed actions: cancelled', [], OrderStateMachine::allowedActions('cancelled', ['method' => 'card', 'status' => 'failed']));
same('Cancel: payment pending -> failed', 'failed', OrderStateMachine::paymentAfterCancel('pending'));
same('Cancel: payment paid -> refunded', 'refunded', OrderStateMachine::paymentAfterCancel('paid'));
same('Cancel: payment failed unchanged', null, OrderStateMachine::paymentAfterCancel('failed'));

// ---------------------------------------------------------------- ReturnStateMachine (exhaustif)
$returnStatuses = ['requested', 'approved', 'received', 'refunded', 'rejected'];
$valid = ['requested>approved', 'requested>rejected', 'approved>received', 'received>refunded'];
foreach ($returnStatuses as $from) {
    foreach ($returnStatuses as $to) {
        $ok = in_array("{$from}>{$to}", $valid, true);
        same("Return {$from} -> {$to} " . ($ok ? 'allowed' : 'refused'), $ok, ReturnStateMachine::can($from, $to));
    }
}
same('Return next(requested)', ['approved', 'rejected'], ReturnStateMachine::next('requested'));
same('Return next(unknown)', [], ReturnStateMachine::next('lost'));
check('Received restocks (size)', ReturnStateMachine::restocks('received', 'size_too_small'));
check('Received does not restock a defect', !ReturnStateMachine::restocks('received', 'defect'));
check('Approved does not restock', !ReturnStateMachine::restocks('approved', 'changed_mind'));
check('Refunded does not restock', !ReturnStateMachine::restocks('refunded', 'changed_mind'));

// ---------------------------------------------------------------- Saisie des montants (admin)
same('Price "49.90"', 4990, Money::parsePositive('49.90'));
same('Price "49.9"', 4990, Money::parsePositive('49.9'));
same('Price "49"', 4900, Money::parsePositive('49'));
same('Price " 12.50 " (trimmed)', 1250, Money::parsePositive(' 12.50 '));
same('Price "0.01"', 1, Money::parsePositive('0.01'));
same('Price with comma "49,90" refused', null, Money::parsePositive('49,90'));
same('Price with 3 decimals refused', null, Money::parsePositive('49.999'));
same('Negative price refused', null, Money::parsePositive('-5'));
same('Negative decimal price refused', null, Money::parsePositive('-0.50'));
same('Zero refused', null, Money::parsePositive('0'));
same('Zero with decimals refused', null, Money::parsePositive('0.00'));
same('Empty refused', null, Money::parsePositive(''));
same('Float refused', null, Money::parsePositive(49.9));
same('Text refused', null, Money::parsePositive('abc'));
same('Exponent refused', null, Money::parsePositive('1e3'));
same('Over DECIMAL(10,2) refused', null, Money::parsePositive('100000000'));
same('Largest DECIMAL(10,2)', 9999999999, Money::parsePositive('99999999.99'));

// ---------------------------------------------------------------- Slugs
same('Slug simple', 'linen-shirt', Slug::from('Linen Shirt'));
same('Slug accents', 'veste-ete-legere', Slug::from('Veste Été Légère'));
same('Slug cedilla and ligature', 'garcon-coeur', Slug::from('Garçon Cœur'));
same('Slug German', 'strasse-grun', Slug::from('Straße Grün'));
same('Slug punctuation collapsed', 'tee-shirt-100-cotton', Slug::from('  Tee-shirt -- 100% cotton!  '));
same('Slug apostrophe', 'levis-style-denim', Slug::from("Levi's style denim"));
same('Slug ampersand', 'black-and-white', Slug::from('Black & White'));
same('Slug empty fallback', 'product', Slug::from('***'));
check('Slug length capped', strlen(Slug::from(str_repeat('a', 300))) <= 170);
$taken = ['linen-shirt', 'linen-shirt-2'];
same('Slug unique: free', 'wool-coat', Slug::unique('wool-coat', static fn (string $s): bool => in_array($s, $taken, true)));
same('Slug unique: duplicates -> -3', 'linen-shirt-3', Slug::unique('linen-shirt', static fn (string $s): bool => in_array($s, $taken, true)));
same('Slug unique: one duplicate -> -2', 'tee-2', Slug::unique('tee', static fn (string $s): bool => $s === 'tee'));

// ---------------------------------------------------------------- Produit (admin)
$product = ['name' => 'Linen Shirt', 'category_id' => '5', 'collection_id' => 3, 'gender' => 'men', 'unit_cost_eur' => '12.50',
    'image_url' => 'https://cdn.example.com/a.jpg', 'prices' => ['EUR' => '49.90', 'GBP' => '42.00', 'USD' => '54', 'MAD' => '549']];
[$data, $prices] = AdminCatalogService::validateProductFields($product);
same('Product valid: cost in cents', 1250, $data['unit_cost_eur']);
same('Product valid: 4 prices in cents', ['EUR' => 4990, 'GBP' => 4200, 'USD' => 5400, 'MAD' => 54900], $prices);
same('Product valid: ids as int', [5, 3], [$data['category_id'], $data['collection_id']]);
$fields = static function (array $input): array {
    try {
        AdminCatalogService::validateProductFields($input);
        return [];
    } catch (ValidationException $e) {
        return array_keys($e->getFields());
    }
};
same('Product: missing GBP price refused', ['prices.GBP'], $fields(['prices' => ['EUR' => '49.90', 'USD' => '54', 'MAD' => '549']] + $product));
same('Product: missing MAD price refused', ['prices.MAD'], $fields(['prices' => ['EUR' => '49.90', 'GBP' => '42', 'USD' => '54']] + $product));
same('Product: zero cost refused', ['unit_cost_eur'], $fields(['unit_cost_eur' => '0'] + $product));
same('Product: comma price refused', ['prices.EUR'], $fields(['prices' => ['EUR' => '49,90', 'GBP' => '42', 'USD' => '54', 'MAD' => '549']] + $product));
same('Product: unknown gender refused', ['gender'], $fields(['gender' => 'other'] + $product));
same('Product: empty name refused', ['name'], $fields(['name' => '  '] + $product));
check('Image: https accepted', AdminCatalogService::imageUrlError('https://cdn.example.com/img/a.jpg') === null);
check('Image: http accepted', AdminCatalogService::imageUrlError('http://localhost:8000/img/a.jpg') === null);
check('Image: site path accepted', AdminCatalogService::imageUrlError('/assets/img/products/a.svg') === null);
foreach (['javascript:alert(1)', 'JavaScript:alert(1)', 'data:image/png;base64,AAAA', '//evil.example/a.jpg', 'ftp://x.example/a.jpg',
          'img/a.jpg', 'https://x.example/a b.jpg', '/a.jpg" onerror="x', 'https:/x'] as $bad) {
    check("Image refused: {$bad}", AdminCatalogService::imageUrlError($bad) !== null);
}
same('Activation: complete', [], AdminCatalogService::activationProblems(['EUR' => 1, 'GBP' => 1, 'USD' => 1, 'MAD' => 1], 1));
same('Activation: missing MAD price', ['prices'], array_keys(AdminCatalogService::activationProblems(['EUR' => 1, 'GBP' => 1, 'USD' => 1], 1)));
same('Activation: missing USD and variant', ['prices', 'variants'], array_keys(AdminCatalogService::activationProblems(['EUR' => 1, 'GBP' => 1], 0)));
same('Stock: valid adjustment', [-3, 'damaged'], AdminCatalogService::validateStockAdjustment(['delta' => '-3', 'reason' => 'damaged']));
throws('Stock: zero delta refused', ValidationException::class, static fn () => AdminCatalogService::validateStockAdjustment(['delta' => 0, 'reason' => 'restock']));
throws('Stock: decimal delta refused', ValidationException::class, static fn () => AdminCatalogService::validateStockAdjustment(['delta' => '1.5', 'reason' => 'restock']));
throws('Stock: unknown reason refused', ValidationException::class, static fn () => AdminCatalogService::validateStockAdjustment(['delta' => 5, 'reason' => 'gift']));
same('Variant: SKU upper-cased', 'ULT-TEE-M', AdminCatalogService::validateVariant(['sku' => ' ult-tee-m ', 'size' => 'M', 'color' => 'Black'])['sku']);
throws('Variant: SKU with space refused', ValidationException::class, static fn () => AdminCatalogService::validateVariant(['sku' => 'ULT TEE', 'size' => 'M', 'color' => 'Black']));
throws('Variant: negative stock refused', ValidationException::class, static fn () => AdminCatalogService::validateVariant(['sku' => 'ULT-1', 'size' => 'M', 'color' => 'Black', 'stock' => -1]));
same('Bool "0" -> false', false, AdminCatalogService::bool('0', 'is_active'));
throws('Bool "yes" refused', ValidationException::class, static fn () => AdminCatalogService::bool('yes', 'is_active'));

// ---------------------------------------------------------------- Expédition et recherche (admin)
same('Shipping valid (tracking upper-cased)', ['carrier' => 'DHL', 'tracking_number' => 'JD0123456789'], AdminOrderService::validateShipping(['carrier' => 'DHL', 'tracking_number' => 'jd0123456789']));
throws('Shipping: unknown carrier refused', ValidationException::class, static fn () => AdminOrderService::validateShipping(['carrier' => 'Pigeon', 'tracking_number' => 'ABC12345']));
throws('Shipping: tracking too short refused', ValidationException::class, static fn () => AdminOrderService::validateShipping(['carrier' => 'UPS', 'tracking_number' => 'AB12']));
throws('Shipping: tracking with dash refused', ValidationException::class, static fn () => AdminOrderService::validateShipping(['carrier' => 'UPS', 'tracking_number' => 'AB-123456']));
same('Search "ULT-000123"', ['order_id' => 123, 'email' => null], AdminOrderService::parseSearch('ULT-000123'));
same('Search "ult123"', ['order_id' => 123, 'email' => null], AdminOrderService::parseSearch('ult123'));
same('Search e-mail', ['order_id' => null, 'email' => 'ann@'], AdminOrderService::parseSearch(' ann@ '));

// ---------------------------------------------------------------- Codes promo (admin)
$coupon = ['code' => ' spring_25 ', 'discount_percent' => '15', 'start_date' => '2027-03-01', 'end_date' => '2027-03-31', 'max_uses' => '', 'utm_campaign' => 'ss27_launch'];
$c = CouponAdminService::validate($coupon, null);
same('Coupon: code upper-cased', 'SPRING_25', $c['code']);
same('Coupon: percent normalised', '15.00', $c['discount_percent']);
same('Coupon: empty max_uses = no limit', null, $c['max_uses']);
$cfields = static function (array $input, ?array $existing = null): array {
    try {
        CouponAdminService::validate($input, $existing);
        return [];
    } catch (ValidationException $e) {
        return array_keys($e->getFields());
    }
};
same('Coupon: code too short', ['code'], $cfields(['code' => 'AB1'] + $coupon));
same('Coupon: code with space', ['code'], $cfields(['code' => 'SPRING 25'] + $coupon));
same('Coupon: 0% refused', ['discount_percent'], $cfields(['discount_percent' => '0'] + $coupon));
same('Coupon: 0.5% refused', ['discount_percent'], $cfields(['discount_percent' => '0.5'] + $coupon));
same('Coupon: 100% accepted', [], $cfields(['discount_percent' => '100'] + $coupon));
same('Coupon: 100.01% refused', ['discount_percent'], $cfields(['discount_percent' => '100.01'] + $coupon));
same('Coupon: 3 decimals refused', ['discount_percent'], $cfields(['discount_percent' => '12.555'] + $coupon));
same('Coupon: end before start refused', ['end_date'], $cfields(['end_date' => '2027-02-28'] + $coupon));
same('Coupon: same start and end accepted', [], $cfields(['end_date' => '2027-03-01'] + $coupon));
same('Coupon: max_uses 0 refused', ['max_uses'], $cfields(['max_uses' => '0'] + $coupon));
same('Coupon: utm required on creation', ['utm_campaign'], $cfields(['utm_campaign' => ''] + $coupon));
same('Coupon: utm upper case refused', ['utm_campaign'], $cfields(['utm_campaign' => 'SS27'] + $coupon));
$legacy = ['id' => 1, 'code' => 'WELCOME10', 'discount_percent' => '10.00', 'start_date' => null, 'end_date' => null, 'max_uses' => null, 'times_used' => 4, 'utm_campaign' => null, 'is_active' => true];
same('Legacy coupon without utm: other fields editable', [], $cfields(['code' => 'WELCOME10', 'discount_percent' => '12', 'utm_campaign' => ''], $legacy));
same('Used coupon: code locked', ['code'], $cfields(['code' => 'WELCOME15', 'discount_percent' => '10', 'utm_campaign' => ''], $legacy));
same('Used coupon: utm locked', ['utm_campaign'], $cfields(['code' => 'WELCOME10', 'discount_percent' => '10', 'utm_campaign' => 'new_one'], $legacy));
same('Used coupon: max_uses below times_used refused', ['max_uses'], $cfields(['code' => 'WELCOME10', 'discount_percent' => '10', 'max_uses' => '3'], $legacy));
$unused = ['times_used' => 0, 'utm_campaign' => 'aw26_launch', 'code' => 'AW26LAUNCH'] + $legacy;
same('Unused coupon: code and utm editable', [], $cfields(['code' => 'AW26START', 'discount_percent' => '20', 'utm_campaign' => 'aw26_start'], $unused));
same('Unused coupon: utm cannot be removed', ['utm_campaign'], $cfields(['code' => 'AW26LAUNCH', 'discount_percent' => '20', 'utm_campaign' => ''], $unused));

// ---------------------------------------------------------------- Collections (admin)
$collection = ['name' => 'Spring-Summer 2027', 'season' => 'ss', 'season_year' => '2027', 'launch_date' => '2027-02-18', 'description' => ''];
$v = CollectionAdminService::validate($collection, null);
same('Collection: season upper-cased, year int, empty description null', ['SS', 2027, null], [$v['season'], $v['season_year'], $v['description']]);
$colfields = static function (array $input, ?array $existing = null): array {
    try {
        CollectionAdminService::validate($input, $existing);
        return [];
    } catch (ValidationException $e) {
        return array_keys($e->getFields());
    }
};
same('Collection: unknown season', ['season'], $colfields(['season' => 'FW'] + $collection));
same('Collection: year 1999 refused', ['season_year'], $colfields(['season_year' => '1999'] + $collection));
same('Collection: year 2101 refused', ['season_year'], $colfields(['season_year' => '2101'] + $collection));
same('Collection: bad date refused', ['launch_date'], $colfields(['launch_date' => '2027-02-30'] + $collection));
same('Collection: empty name refused', ['name'], $colfields(['name' => ''] + $collection));
$withProducts = ['id' => 4, 'name' => 'AW26', 'season' => 'AW', 'season_year' => 2026, 'launch_date' => '2026-10-02', 'description' => null, 'product_count' => 12];
same('Collection with products: rename allowed', [], $colfields(['name' => 'Autumn-Winter 26', 'season' => 'AW', 'season_year' => '2026', 'launch_date' => '2026-10-02'], $withProducts));
same('Collection with products: season/year/date locked', ['season', 'season_year', 'launch_date'], $colfields(['name' => 'X', 'season' => 'SS', 'season_year' => '2027', 'launch_date' => '2026-10-03'], $withProducts));
same('Collection with products: omitted locked fields kept', 2026, CollectionAdminService::validate(['name' => 'X'], $withProducts)['season_year']);
same('Collection without products: all editable', [], $colfields($collection, ['product_count' => 0] + $withProducts));

// ---------------------------------------------------------------- Résultat
$total = $passed + count($failures);
foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL  {$failure}" . PHP_EOL);
}
echo "{$passed}/{$total} tests passed" . PHP_EOL;
exit($failures === [] ? 0 : 1);
