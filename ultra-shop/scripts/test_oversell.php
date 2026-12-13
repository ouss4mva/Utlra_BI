<?php

declare(strict_types=1);

/*
 * Preuve d'absence de survente.
 *   php scripts/test_oversell.php          prépare, teste, puis supprime ses données de test
 *   php scripts/test_oversell.php --keep   garde le produit, les clients et la commande créés
 * Une variante est créée avec un stock de 1. Deux processus PHP lancés en parallèle (proc_open) appellent
 * CheckoutService::placeOrder au même instant, pour deux clients différents.
 * Attendu : une seule commande créée, stock final 0, l'autre processus reçoit un message de stock insuffisant.
 * Code de sortie 1 si le test échoue. Aucun SQL ici : tout passe par les Models et les Services.
 */

require __DIR__ . '/bootstrap.php';

use App\Core\ValidationException;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Geo;
use App\Models\Order;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CheckoutService;

// ---------- Processus enfant : une tentative de commande, résultat en JSON sur la sortie standard
if (($argv[1] ?? '') === '--child') {
    [, , $variantId, $customerId, $cityId, $expected, $startAt] = $argv;
    while (microtime(true) < (float) $startAt) {
        usleep(1000); // départ synchronisé des deux processus
    }
    try {
        $order = (new CheckoutService())->placeOrder([
            'customer_id' => (int) $customerId,
            'items' => [(int) $variantId => 1],
            'coupon_code' => null,
            'country' => 'FR',
            'city_id' => (string) $cityId,
            'address' => '1 rue du Test',
            'postal_code' => '75001',
            'payment_method' => 'bank_transfer',
            'expected_total' => (string) $expected,
            'utm' => null,
            'device' => 'desktop',
        ]);
        echo json_encode(['ok' => true, 'order_id' => $order['order_id']]);
    } catch (ValidationException $e) {
        echo json_encode(['ok' => false, 'status' => $e->getStatus(), 'message' => implode(' ', $e->getFields()) ?: $e->getMessage()]);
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

echo "Preparing: 1 product, 1 variant with stock 1, 2 customers ({$tag})\n";
$productId = $products->create([
    'category_id' => $category['id'], 'collection_id' => $collection['id'], 'name' => 'Oversell Test Tee',
    'slug' => "oversell-test-{$tag}", 'gender' => 'unisex', 'unit_cost_eur' => 500,
]);
$prices->set($productId, 'EUR', 1999);
$variantId = $variants->create($productId, "OVERSELL-{$tag}", 'M', 'Black', 1);
$customerIds = [];
foreach (['a', 'b'] as $who) {
    $customerIds[] = $customers->create([
        'city_id' => $city['id'], 'first_name' => 'Oversell', 'last_name' => strtoupper($who),
        'email' => "oversell-{$who}-{$tag}@example.test",
        'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT), // compte inutilisable
    ]);
}
$expected = (new CheckoutService())->quote([$variantId => 1], 'FR', null, date('Y-m-d'))['total'];

// Deux processus, même instant de départ
$startAt = microtime(true) + 1.0;
$procs = [];
foreach ($customerIds as $customerId) {
    $cmd = [PHP_BINARY, __FILE__, '--child', (string) $variantId, (string) $customerId, (string) $city['id'], (string) $expected, (string) $startAt];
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
    $results[] = json_decode((string) $out, true) ?? ['ok' => false, 'message' => trim($out . ' ' . $err)];
}

foreach ($results as $i => $r) {
    echo "Process " . ($i + 1) . ': ' . ($r['ok'] ? "order {$r['order_id']} created" : "refused ({$r['message']})") . PHP_EOL;
}
$stock = $variants->findActiveByIds([$variantId], 'EUR')[$variantId]['stock_qty'] ?? -1;
$orderIds = array_merge(...array_map(static fn (int $id): array => $orders->idsForCustomer($id), $customerIds));
$successes = count(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
$refusal = current(array_filter($results, static fn (array $r): bool => $r['ok'] === false));

$checks = [
    'exactly one order succeeded' => $successes === 1,
    'exactly one order row in the database' => count($orderIds) === 1,
    'final stock is 0' => $stock === 0,
    'the other process got an out-of-stock message' => $refusal !== false
        && ($refusal['status'] ?? 0) === 409 && str_contains((string) $refusal['message'], 'Oversell Test Tee'),
];
$failed = 0;
foreach ($checks as $label => $ok) {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
}

if (!$keep) {
    $orders->deleteByIds($orderIds);
    foreach ($customerIds as $id) {
        $customers->deleteById($id);
    }
    $variants->deleteForProducts([$productId]);
    $prices->deleteForProducts([$productId]);
    $products->deleteByIds([$productId]);
    echo "Test data removed (use --keep to keep it).\n";
}
echo $failed === 0 ? "RESULT: no oversell\n" : "RESULT: {$failed} check(s) failed\n";
exit($failed === 0 ? 0 : 1);
