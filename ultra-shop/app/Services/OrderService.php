<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Review;
use DateTimeImmutable;

/**
 * Commandes existantes : annulation commune (paiement refusé, client, admin : cancel()),
 * lectures côté client (liste, détail) et annulation par le client. Ne lit jamais la session :
 * le client est toujours passé en paramètre et chaque lecture est filtrée par customer_id.
 */
final class OrderService
{
    public const PER_PAGE = 10;
    /** Moyens annulables par le client (commande et paiement encore 'pending') */
    public const CUSTOMER_CANCELLABLE_METHODS = ['bank_transfer', 'cash_on_delivery'];
    private const CANCEL_TOO_LATE = 'This order has been paid or processed and can no longer be cancelled.';

    public function __construct(
        private readonly Order $orders = new Order(),
        private readonly OrderItem $orderItems = new OrderItem(),
        private readonly Payment $payments = new Payment(),
        private readonly ProductVariant $variants = new ProductVariant(),
        private readonly Coupon $coupons = new Coupon(),
        private readonly ?Database $db = null,
        private readonly Review $reviews = new Review(),
    ) {
    }

    /** Numéro affiché : ULT-000123 (affichage seulement, basé sur order_id). */
    public static function number(int $orderId): string
    {
        return 'ULT-' . str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Annulation commune (paiement refusé, client, admin), dans UNE transaction :
     *   1. verrou sur la commande, son paiement et son expédition ; statut revérifié sous le verrou ;
     *   2. verrous sur les variantes, ordre croissant de variant_id (même ordre que la commande : pas de verrou mortel) ;
     *   3. commande 'cancelled' (UPDATE conditionnel) ;
     *   4. paiement : pending -> failed, paid -> refunded (paid_at conservé) ;
     *   5. stock remis ligne par ligne ; 6. utilisation du code promo rendue (jamais sous 0).
     * $from : statuts de départ acceptés ('pending' seul, ou 'pending' et 'paid' pour l'admin).
     * Un second appel, ou un appel concurrent, ne change rien. La commande reste en base (analyse).
     * @param list<string> $from
     * @return array{from:string, payment_from:?string, payment_to:?string, restocked:int}|null null si rien n'a changé
     */
    public function cancel(int $orderId, array $from = ['pending']): ?array
    {
        return ($this->db ?? Database::instance())->transaction(function () use ($orderId, $from): ?array {
            $order = $this->orders->lockForTransition($orderId);
            if ($order === null || !in_array($order['status'], $from, true)
                || OrderStateMachine::target($order['status'], 'cancel') === null) {
                return null;
            }
            $items = $this->orderItems->listByOrder($orderId); // triées par variant_id
            $this->variants->lockForUpdate(array_column($items, 'variant_id'));
            if (!$this->orders->updateStatusIfCurrent($orderId, $order['status'], 'cancelled')) {
                return null;
            }
            $paymentFrom = $order['payment']['status'] ?? null;
            $paymentTo = OrderStateMachine::paymentAfterCancel($paymentFrom);
            if ($paymentTo !== null) {
                $this->payments->updateIfStatus($orderId, $paymentFrom, $paymentTo);
            }
            $restocked = 0;
            foreach ($items as $item) {
                $this->variants->incrementStock($item['variant_id'], $item['quantity']);
                $restocked += $item['quantity'];
            }
            if ($order['coupon_id'] !== null) {
                $this->coupons->decrementUsed($order['coupon_id']);
            }
            return ['from' => $order['status'], 'payment_from' => $paymentFrom, 'payment_to' => $paymentTo, 'restocked' => $restocked];
        });
    }

    /**
     * Annule une commande encore 'pending' (paiement refusé ou abandonné, annulation par le client) :
     * voir cancel(). @return bool true si la commande vient d'être annulée
     */
    public function cancelUnpaid(int $orderId): bool
    {
        return $this->cancel($orderId, ['pending']) !== null;
    }

    /**
     * Détail d'une commande pour son propriétaire (page de confirmation) ; null si elle n'existe pas
     * ou appartient à un autre client. Nombre de requêtes fixe (Order::findForCustomer).
     * @return array<string, mixed>|null montants {"amount","currency","formatted"}, dates ISO 8601 UTC
     */
    public function detailForCustomer(int $orderId, int $customerId): ?array
    {
        $data = $this->orders->findForCustomer($orderId, $customerId);
        return $data === null ? null : self::format($data);
    }

    /**
     * Commandes du client, 10 par page, filtre facultatif par statut.
     * @return array{items:list<array<string, mixed>>, meta:array{page:int, per_page:int, total:int, pages:int, status:?string}}
     * @throws ValidationException 422 statut inconnu
     */
    public function listForCustomer(int $customerId, mixed $status, mixed $page, int $perPage = self::PER_PAGE): array
    {
        $status = is_string($status) && trim($status) !== '' ? trim($status) : null;
        if ($status !== null && !in_array($status, Order::STATUSES, true)) {
            throw new ValidationException(['status' => 'Unknown order status.']);
        }
        $page = ReturnService::page($page);
        $result = $this->orders->listByCustomer($customerId, $status, $page, $perPage);
        $items = array_map(static fn (array $o): array => [
            'id' => $o['id'],
            'number' => self::number($o['id']),
            'ordered_at' => Clock::iso($o['ordered_at']),
            'status' => $o['status'],
            'currency' => $o['currency'],
            'total' => CatalogService::money($o['total'], $o['currency']),
            'item_count' => $o['item_count'],
            'payment' => $o['payment_method'] === null ? null : ['method' => $o['payment_method'], 'status' => $o['payment_status']],
        ], $result['items']);
        return [
            'items' => $items,
            'meta' => [
                'page' => $page, 'per_page' => $perPage, 'total' => $result['total'],
                'pages' => (int) ceil($result['total'] / $perPage), 'status' => $status,
            ],
        ];
    }

    /**
     * Détail pour l'espace client : le détail de base, plus par ligne le net, la quantité déjà retournée et
     * l'éligibilité au retour ; l'expédition ; les retours ; l'annulation possible ; les avis par produit.
     * Requêtes : 3 (commande, lignes, retours) + 1 (avis du client sur les produits), jamais dans une boucle.
     * @return array<string, mixed>|null null si la commande n'existe pas ou appartient à un autre client
     */
    public function customerDetail(int $orderId, int $customerId, DateTimeImmutable $now, int $windowDays): ?array
    {
        $data = $this->orders->findForCustomer($orderId, $customerId);
        if ($data === null) {
            return null;
        }
        $order = $data['order'];
        $detail = self::format($data);
        $deliveredAt = $order['shipment']['delivered_at'] ?? null;
        $money = static fn (int $cents): array => CatalogService::money($cents, $order['currency']);

        foreach ($data['items'] as $i => $item) {
            $detail['lines'][$i] += [
                'net' => $money($item['quantity'] * $item['unit_price'] - $item['discount_amount']),
                'returned_quantity' => $item['returned_quantity'],
                'refunded' => $money($item['refunded_amount']),
                'return' => ReturnService::lineEligibility(
                    $order['status'], $deliveredAt, $item['quantity'], $item['returned_quantity'], $now, $windowDays
                ),
            ];
        }

        // Avis : un par produit (plusieurs lignes peuvent être des variantes du même produit)
        $products = [];
        foreach ($data['items'] as $item) {
            $products[$item['product_id']] ??= ['product_id' => $item['product_id'], 'name' => $item['name'], 'slug' => $item['slug']];
        }
        $existing = $this->reviews->findByCustomerAndProducts($customerId, array_keys($products));
        $detail['reviews'] = array_values(array_map(static fn (array $p): array => $p + [
            'can_review' => $order['status'] === 'delivered', // commande livrée : le client a reçu ces produits
            'review' => isset($existing[$p['product_id']]) ? ReviewService::present($existing[$p['product_id']]) : null,
        ], $products));

        $refusal = self::cancelRefusal($order);
        $detail['can_cancel'] = $refusal === null;
        $detail['return_window_days'] = $windowDays;
        return $detail;
    }

    /**
     * Annulation par le client : seulement une commande 'pending' dont le paiement 'pending' est un virement
     * ou un paiement à la livraison. Réutilise cancelUnpaid (stock et code promo rendus).
     * @throws HttpException 404 commande inexistante ou d'un autre client
     * @throws ValidationException 409 annulation refusée (avec le motif)
     */
    public function cancelByCustomer(int $orderId, int $customerId): void
    {
        $order = $this->orders->findByIdForCustomer($orderId, $customerId) ?? throw HttpException::notFound('Order not found');
        $refusal = self::cancelRefusal($order);
        if ($refusal !== null) {
            throw new ValidationException(['order' => $refusal], $refusal, 409);
        }
        // UPDATE conditionnel : si l'admin a encaissé entre-temps, rien n'est annulé
        if (!$this->cancelUnpaid($orderId)) {
            throw new ValidationException(['order' => self::CANCEL_TOO_LATE], self::CANCEL_TOO_LATE, 409);
        }
    }

    /**
     * Pourquoi le client ne peut pas annuler cette commande (null = il peut).
     * @param array<string, mixed> $order ligne de Order (avec payment)
     */
    public static function cancelRefusal(array $order): ?string
    {
        $payment = $order['payment'];
        if ($order['status'] !== 'pending' || $payment === null || $payment['status'] !== 'pending') {
            return $order['status'] === 'cancelled' ? 'This order is already cancelled.' : self::CANCEL_TOO_LATE;
        }
        if (!in_array($payment['method'], self::CUSTOMER_CANCELLABLE_METHODS, true)) {
            return 'Card and PayPal orders cannot be cancelled here. Please contact customer service.';
        }
        return null;
    }

    /**
     * Mise en forme commune : lignes, totaux, paiement, expédition, retours. Dates ISO 8601 UTC.
     * @param array{order:array<string, mixed>, items:list<array<string, mixed>>, returns:list<array<string, mixed>>} $data
     * @return array<string, mixed>
     */
    public static function format(array $data): array
    {
        $order = $data['order'];
        $money = static fn (int $cents): array => CatalogService::money($cents, $order['currency']);
        $subtotal = 0;
        $discount = 0;
        $lines = [];
        foreach ($data['items'] as $item) {
            $lineTotal = $item['unit_price'] * $item['quantity'];
            $subtotal += $lineTotal;
            $discount += $item['discount_amount'];
            $lines[] = [
                'order_item_id' => $item['order_item_id'],
                'product_id' => $item['product_id'],
                'variant_id' => $item['variant_id'],
                'name' => $item['name'],
                'slug' => $item['slug'],
                'size' => $item['size'],
                'color' => $item['color'],
                'image_url' => $item['image_url'],
                'quantity' => $item['quantity'],
                'unit_price' => $money($item['unit_price']),
                'line_total' => $money($lineTotal),
                'discount' => $money($item['discount_amount']),
            ];
        }
        $shipment = $order['shipment'];
        return [
            'id' => $order['id'],
            'number' => self::number($order['id']),
            'ordered_at' => Clock::iso($order['ordered_at']),
            'status' => $order['status'],
            'currency' => $order['currency'],
            'payment' => $order['payment'] === null ? null : [
                'method' => $order['payment']['method'],
                'status' => $order['payment']['status'],
                'paid_at' => Clock::iso($order['payment']['paid_at']),
            ],
            'shipment' => $shipment === null ? null : [
                'carrier' => $shipment['carrier'],
                'tracking_number' => $shipment['tracking_number'],
                'status' => $shipment['status'],
                'shipped_at' => Clock::iso($shipment['shipped_at']),
                'delivered_at' => Clock::iso($shipment['delivered_at']),
            ],
            'lines' => $lines,
            'subtotal' => $money($subtotal),
            'coupon' => $order['coupon_code'],
            'discount' => $money($discount),
            'shipping_fee' => $money($order['shipping_fee']),
            'total' => $money($order['total']),
            'address' => [
                'line' => $order['address'],
                'postal_code' => $order['postal_code'],
                'city' => $order['city_name'],
                'country' => $order['country_name'],
                'country_iso' => $order['country_iso'],
            ],
            'returns' => array_map([ReturnService::class, 'present'], $data['returns']),
        ];
    }
}
