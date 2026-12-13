<?php

declare(strict_types=1);

/*
 * Preuve du verrou sur les retours : deux demandes simultanées sur la même ligne ne dépassent pas sa quantité.
 *   php scripts/test_return_race.php          prépare, teste, puis supprime ses données de test
 *   php scripts/test_return_race.php --keep   garde le produit, le client, la commande et les retours créés
 * Une commande livrée (hier) contient une ligne de 2 articles. Deux processus PHP lancés en parallèle (proc_open)
 * demandent au même instant le retour des 2 articles via ReturnService::request.
 * Attendu : un seul retour créé, quantité retournée 2, remboursement = net de la ligne, l'autre reçoit un refus.
 * Code de sortie 1 si le test échoue. Aucun SQL ici : tout passe par les Models et les Services.
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Clock;
use App\Core\HttpException;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Geo;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Services\CheckoutService;
use App\Services\ReturnService;

// ---------- Processus enfant : une demande de retour, résultat en JSON sur la sortie standard
if (($argv[1] ?? '') === '--child') {
    [, , $customerId, $itemId, $startAt] = $argv;
    while (microtime(true) < (float) $startAt) {
        usleep(1000); // départ synchronisé des deux processus
    }
    try {
        $r = (new ReturnService(30))->request((int) $customerId, $itemId, 2, 'defect', Clock::now());
        echo json_encode(['ok' => true, 'return_id' => $r['id'], 'refund' => $r['refund']['amount']]);
    } catch (HttpException $e) {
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
$returns = new OrderReturn();

$category = (new Category())->findBySlug('t-shirts') ?? exit("Reference data missing (category t-shirts).\n");
$collection = (new Collection())->findByCode('AW26') ?? exit("Reference data missing (collection AW26).\n");
$city = (new Geo())->citiesByCountryIso('FR')[0] ?? exit("Reference data missing (French city).\n");

echo "Preparing: 1 product, 1 customer, 1 delivered order with a line of 2 units ({$tag})\n";
$productId = $products->create([
    'category_id' => $category['id'], 'collection_id' => $collection['id'], 'name' => 'Return Race Tee',
    'slug' => "return-race-test-{$tag}", 'gender' => 'unisex', 'unit_cost_eur' => 500,
]);
$prices->set($productId, 'EUR', 4999);
$variantId = $variants->create($productId, "RETURNRACE-{$tag}", 'M', 'Black', 5);
$customerId = $customers->create([
    'city_id' => $city['id'], 'first_name' => 'Return', 'last_name' => 'Race',
    'email' => "return-race-{$tag}@example.test",
    'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT), // compte inutilisable
]);
$checkout = new CheckoutService();
$expected = $checkout->quote([$variantId => 2], 'FR', null, date('Y-m-d'))['total'];
$orderId = $checkout->placeOrder([
    'customer_id' => $customerId, 'items' => [$variantId => 2], 'coupon_code' => null, 'country' => 'FR',
    'city_id' => (string) $city['id'], 'address' => '1 rue du Test', 'postal_code' => '75001',
    'payment_method' => 'bank_transfer', 'expected_total' => (string) $expected, 'utm' => null, 'device' => 'desktop',
])['order_id'];
// Livraison simulée (le parcours admin arrive au prompt 7) : payée, expédiée avant-hier, livrée hier
(new Payment())->updateIfStatus($orderId, 'pending', 'paid', true);
$orders->updateStatusIfCurrent($orderId, 'pending', 'paid');
$orders->updateStatusIfCurrent($orderId, 'paid', 'shipped');
(new Shipment())->create($orderId, 'TestCarrier', "TRK-{$tag}", 'delivered',
    Clock::now()->modify('-2 days')->format('Y-m-d H:i:s'), Clock::now()->modify('-1 day')->format('Y-m-d H:i:s'));
$orders->updateStatusIfCurrent($orderId, 'shipped', 'delivered');
$item = $orders->findForCustomer($orderId, $customerId)['items'][0];
$net = $item['quantity'] * $item['unit_price'] - $item['discount_amount'];

// Deux processus, même instant de départ
$startAt = microtime(true) + 1.0;
$procs = [];
foreach ([1, 2] as $n) {
    $cmd = [PHP_BINARY, __FILE__, '--child', (string) $customerId, (string) $item['order_item_id'], (string) $startAt];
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
    echo 'Process ' . ($i + 1) . ': ' . ($r['ok'] ? "return {$r['return_id']} created" : "refused ({$r['message']})") . PHP_EOL;
}

$successes = count(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
$refusal = current(array_filter($results, static fn (array $r): bool => $r['ok'] === false));
$returnedQty = $returns->returnedQuantityForItem($item['order_item_id']);
$refunded = $returns->refundedAmountForItem($item['order_item_id']);
$checks = [
    'exactly one return succeeded' => $successes === 1,
    'returned quantity is 2 (never more than the line)' => $returnedQty === 2,
    'refund equals the line net exactly' => $refunded === $net,
    'the other request was refused (422)' => $refusal !== false && ($refusal['status'] ?? 0) === 422,
];
$failed = 0;
foreach ($checks as $label => $ok) {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
}

if (!$keep) {
    $returns->deleteForOrders([$orderId]);
    $orders->deleteByIds([$orderId]); // lignes, paiement et expédition partent en cascade
    $customers->deleteById($customerId);
    $variants->deleteForProducts([$productId]);
    $prices->deleteForProducts([$productId]);
    $products->deleteByIds([$productId]);
    echo "Test data removed (use --keep to keep it).\n";
}
echo $failed === 0 ? "RESULT: the lock holds, no over-return\n" : "RESULT: {$failed} check(s) failed\n";
exit($failed === 0 ? 0 : 1);
