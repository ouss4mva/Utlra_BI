<?php

declare(strict_types=1);

/*
 * Preuve du verrou des transitions admin : deux expéditions simultanées de la même commande payée.
 *   php scripts/test_concurrent_transition.php          prépare, teste, puis supprime ses données de test
 *   php scripts/test_concurrent_transition.php --keep   garde le produit, le client et la commande créés
 * Une commande par virement est créée puis marquée payée (AdminOrderService, action mark_paid). Deux processus PHP
 * lancés au même instant (proc_open) demandent l'action 'ship' avec deux numéros de suivi différents.
 * Attendu : une seule réussite, l'autre reçoit 409, une seule ligne dans shipments, commande 'shipped'.
 * Les actions sont journalisées avec admin_id 0 (script). Code de sortie 1 si le test échoue. Aucun SQL ici.
 */

require __DIR__ . '/bootstrap.php';

use App\Core\HttpException;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Geo;
use App\Models\Order;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Services\AdminOrderService;
use App\Services\CheckoutService;
use App\Services\OrderService;

const SCRIPT_ADMIN_ID = 0;

// ---------- Processus enfant : une expédition, résultat en JSON sur la sortie standard
if (($argv[1] ?? '') === '--child') {
    [, , $orderId, $tracking, $startAt] = $argv;
    while (microtime(true) < (float) $startAt) {
        usleep(1000); // départ synchronisé des deux processus
    }
    try {
        (new AdminOrderService())->action((int) $orderId, 'ship', ['carrier' => 'DHL', 'tracking_number' => $tracking], SCRIPT_ADMIN_ID);
        echo json_encode(['ok' => true, 'tracking' => $tracking]);
    } catch (HttpException $e) {
        echo json_encode(['ok' => false, 'status' => $e->getStatus(), 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'status' => 500, 'message' => $e->getMessage()]);
    }
    exit(0);
}

// ---------- Processus parent
$keep = in_array('--keep', $argv, true);
$tag = date('YmdHis') . '-' . bin2hex(random_bytes(2));
$products = new Product();
$variants = new ProductVariant();
$prices = new Price();
$customers = new Customer();
$orders = new Order();

$category = (new Category())->findBySlug('t-shirts') ?? exit("Reference data missing (category t-shirts).\n");
$collection = (new Collection())->findByCode('AW26') ?? exit("Reference data missing (collection AW26).\n");
$city = (new Geo())->citiesByCountryIso('FR')[0] ?? exit("Reference data missing (French city).\n");

echo "Preparing: 1 product, 1 customer, 1 paid bank-transfer order ({$tag})\n";
$productId = $products->create([
    'category_id' => $category['id'], 'collection_id' => $collection['id'], 'name' => 'Ship Race Tee',
    'slug' => "ship-race-test-{$tag}", 'gender' => 'unisex', 'unit_cost_eur' => 500,
]);
foreach (['EUR' => 4999, 'GBP' => 4299, 'USD' => 5499, 'MAD' => 54900] as $currency => $cents) {
    $prices->set($productId, $currency, $cents);
}
$variantId = $variants->create($productId, 'SHIPRACE-' . strtoupper(str_replace('-', '', $tag)), 'M', 'Black', 5);
$customerId = $customers->create([
    'city_id' => $city['id'], 'first_name' => 'Ship', 'last_name' => 'Race',
    'email' => "ship-race-{$tag}@example.test",
    'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT), // compte inutilisable
]);
$checkout = new CheckoutService();
$expected = $checkout->quote([$variantId => 1], 'FR', null, date('Y-m-d'))['total'];
$orderId = $checkout->placeOrder([
    'customer_id' => $customerId, 'items' => [$variantId => 1], 'coupon_code' => null, 'country' => 'FR',
    'city_id' => (string) $city['id'], 'address' => '1 rue du Test', 'postal_code' => '75001',
    'payment_method' => 'bank_transfer', 'expected_total' => (string) $expected, 'utm' => null, 'device' => 'desktop',
])['order_id'];
(new AdminOrderService())->action($orderId, 'mark_paid', [], SCRIPT_ADMIN_ID);
echo 'Order ' . OrderService::number($orderId) . " is paid; two processes now ship it at the same instant\n";

$startAt = microtime(true) + 1.0;
$procs = [];
foreach (['TRACKAAA111', 'TRACKBBB222'] as $tracking) {
    $cmd = [PHP_BINARY, __FILE__, '--child', (string) $orderId, $tracking, (string) $startAt];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $procs[] = [$proc, $pipes];
}
$results = [];
foreach ($procs as [$proc, $pipes]) {
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $results[] = json_decode((string) $out, true) ?? ['ok' => false, 'status' => 0, 'message' => trim($out . ' ' . $err)];
}
foreach ($results as $i => $r) {
    echo 'Process ' . ($i + 1) . ': ' . ($r['ok'] ? "shipped ({$r['tracking']})" : "refused {$r['status']} ({$r['message']})") . PHP_EOL;
}

$successes = count(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
$refusal = current(array_filter($results, static fn (array $r): bool => $r['ok'] === false));
$order = $orders->findById($orderId);
$checks = [
    'exactly one shipment succeeded' => $successes === 1,
    'the other one got 409 Conflict' => $refusal !== false && ($refusal['status'] ?? 0) === 409,
    'a single shipments row exists' => (new Shipment())->countByOrder($orderId) === 1,
    "order status is 'shipped'" => $order['status'] === 'shipped',
    'shipment is in transit with a tracking number' => ($order['shipment']['status'] ?? null) === 'in_transit'
        && in_array($order['shipment']['tracking_number'] ?? null, ['TRACKAAA111', 'TRACKBBB222'], true),
];
$failed = 0;
foreach ($checks as $label => $ok) {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
}

if (!$keep) {
    $orders->deleteByIds([$orderId]); // lignes, paiement et expédition partent en cascade
    $customers->deleteById($customerId);
    $variants->deleteForProducts([$productId]);
    $prices->deleteForProducts([$productId]);
    $products->deleteByIds([$productId]);
    echo "Test data removed (use --keep to keep it).\n";
}
echo $failed === 0 ? "RESULT: the lock holds, one shipment only\n" : "RESULT: {$failed} check(s) failed\n";
exit($failed === 0 ? 0 : 1);
