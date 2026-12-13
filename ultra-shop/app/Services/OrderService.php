<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;

/**
 * Commandes existantes : annulation d'une commande non payée (réutilisée par l'admin au prompt 7)
 * et détail pour l'affichage. Ne lit jamais la session.
 */
final class OrderService
{
    public function __construct(
        private readonly Order $orders = new Order(),
        private readonly OrderItem $orderItems = new OrderItem(),
        private readonly Payment $payments = new Payment(),
        private readonly ProductVariant $variants = new ProductVariant(),
        private readonly Coupon $coupons = new Coupon(),
        private readonly ?Database $db = null,
    ) {
    }

    /** Numéro affiché : ULT-000123 (affichage seulement, basé sur order_id). */
    public static function number(int $orderId): string
    {
        return 'ULT-' . str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Annule une commande encore 'pending' : commande 'cancelled', paiement 'failed', stock remis ligne par ligne
     * (ordre croissant de variant_id), utilisation du code promo rendue (jamais sous 0).
     * UPDATE conditionnels : un second appel est sans effet. La commande reste en base (analyse).
     * @return bool true si la commande vient d'être annulée
     */
    public function cancelUnpaid(int $orderId): bool
    {
        return ($this->db ?? Database::instance())->transaction(function () use ($orderId): bool {
            $order = $this->orders->findById($orderId);
            if ($order === null || !$this->orders->updateStatusIfCurrent($orderId, 'pending', 'cancelled')) {
                return false;
            }
            $this->payments->updateIfStatus($orderId, 'pending', 'failed');
            foreach ($this->orderItems->listByOrder($orderId) as $item) { // déjà triées par variant_id
                $this->variants->incrementStock($item['variant_id'], $item['quantity']);
            }
            if ($order['coupon_id'] !== null) {
                $this->coupons->decrementUsed($order['coupon_id']);
            }
            return true;
        });
    }

    /**
     * Détail d'une commande pour son propriétaire ; null si elle n'existe pas ou appartient à un autre client.
     * @return array<string, mixed>|null montants {"amount","currency","formatted"}
     */
    public function detailForCustomer(int $orderId, int $customerId): ?array
    {
        $order = $this->orders->findByIdForCustomer($orderId, $customerId);
        if ($order === null) {
            return null;
        }
        $items = $this->orderItems->listByOrder($orderId);
        $money = static fn (int $cents): array => CatalogService::money($cents, $order['currency']);
        $subtotal = 0;
        $discount = 0;
        $lines = [];
        foreach ($items as $item) {
            $lineTotal = $item['unit_price'] * $item['quantity'];
            $subtotal += $lineTotal;
            $discount += $item['discount_amount'];
            $lines[] = [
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
        return [
            'id' => $order['id'],
            'number' => self::number($order['id']),
            'ordered_at' => $order['ordered_at'],
            'status' => $order['status'],
            'currency' => $order['currency'],
            'payment' => $order['payment'] === null ? null : [
                'method' => $order['payment']['method'],
                'status' => $order['payment']['status'],
                'paid_at' => $order['payment']['paid_at'],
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
        ];
    }
}
