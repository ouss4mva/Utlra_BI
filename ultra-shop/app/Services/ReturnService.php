<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\OrderReturn;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Demandes de retour par le client. Ne lit jamais la session : le client et « maintenant » sont passés en paramètres.
 *  - éligible : commande 'delivered' et maintenant <= shipments.delivered_at + window_days (limite incluse) ;
 *  - quantité retournable = quantité de la ligne − retours non rejetés ;
 *  - remboursement en centimes, sur le net de la ligne, frais de port exclus (computeRefund) ;
 *  - création en 'requested' dans une transaction qui verrouille la ligne (SELECT ... FOR UPDATE).
 * Le client ne change jamais le statut d'un retour : c'est l'admin (prompt 7).
 */
final class ReturnService
{
    public const PER_PAGE = 20;

    private readonly int $windowDays;

    public function __construct(
        ?int $windowDays = null,
        private readonly OrderReturn $returns = new OrderReturn(),
        private readonly ?Database $db = null,
    ) {
        $this->windowDays = $windowDays ?? (int) Config::get('returns.window_days', 30);
    }

    public function windowDays(): int
    {
        return $this->windowDays;
    }

    /**
     * Remboursement d'une demande, en centimes, sans flottant (fonction pure).
     *  - la demande reprend tout ce qui reste de la ligne : net − remboursements déjà demandés (le dernier retour complète) ;
     *  - sinon : plancher(net × quantité demandée / quantité de la ligne).
     * La somme des remboursements d'une ligne ne dépasse donc jamais son net.
     *
     * @param int $net             quantity × unit_price − discount_amount de la ligne
     * @param int $lineQuantity    quantité commandée
     * @param int $requested       quantité demandée
     * @param int $alreadyRefunded remboursements des retours non rejetés de la ligne
     * @param int $alreadyReturned quantité des retours non rejetés de la ligne
     * @throws InvalidArgumentException quantité hors limites (le service vérifie avant d'appeler)
     */
    public static function computeRefund(int $net, int $lineQuantity, int $requested, int $alreadyRefunded, int $alreadyReturned): int
    {
        $remaining = $lineQuantity - $alreadyReturned;
        if ($net < 0 || $lineQuantity < 1 || $alreadyReturned < 0 || $alreadyRefunded < 0 || $requested < 1 || $requested > $remaining) {
            throw new InvalidArgumentException('Invalid refund parameters');
        }
        $left = max(0, $net - $alreadyRefunded);
        if ($requested === $remaining) {
            return $left;
        }
        return min($left, intdiv($net * $requested, $lineQuantity)); // plancher : $net >= 0
    }

    /** Date limite de retour : delivered_at (UTC) + window_days. */
    public static function deadline(string $deliveredAt, int $windowDays): DateTimeImmutable
    {
        return Clock::fromDb($deliveredAt)->modify("+{$windowDays} days");
    }

    /** Fenêtre ouverte : maintenant <= delivered_at + window_days (la limite exacte est encore acceptée). */
    public static function withinWindow(string $deliveredAt, DateTimeImmutable $now, int $windowDays): bool
    {
        return $now <= self::deadline($deliveredAt, $windowDays);
    }

    /**
     * Éligibilité d'une ligne à partir de données déjà lues (fonction pure).
     * @return array{eligible:bool, returnable_quantity:int, deadline:?string, reason:?string} deadline en ISO 8601 UTC
     */
    public static function lineEligibility(
        string $orderStatus,
        ?string $deliveredAt,
        int $quantity,
        int $returnedQuantity,
        DateTimeImmutable $now,
        int $windowDays,
    ): array {
        $refuse = static fn (string $reason, ?string $deadline = null): array =>
            ['eligible' => false, 'returnable_quantity' => 0, 'deadline' => $deadline, 'reason' => $reason];

        if ($orderStatus !== 'delivered') {
            return $refuse('Returns are possible once the order has been delivered.');
        }
        if ($deliveredAt === null) {
            return $refuse('The delivery date of this order is unknown. Please contact customer service.');
        }
        $deadline = self::deadline($deliveredAt, $windowDays);
        $iso = Clock::isoOf($deadline);
        if ($now > $deadline) {
            return $refuse('The return period ended on ' . $deadline->format('j M Y') . '.', $iso);
        }
        $remaining = $quantity - $returnedQuantity;
        if ($remaining <= 0) {
            return $refuse('All units of this item have already been returned.', $iso);
        }
        return ['eligible' => true, 'returnable_quantity' => $remaining, 'deadline' => $iso, 'reason' => null];
    }

    /**
     * Quantité retournable et date limite d'une ligne du client.
     * @return array{eligible:bool, returnable_quantity:int, deadline:?string, reason:?string}
     * @throws HttpException 404 si la ligne n'existe pas ou appartient à un autre client
     */
    public function eligibility(int $orderItemId, int $customerId, DateTimeImmutable $now): array
    {
        $item = $this->returns->findItemForCustomer($orderItemId, $customerId) ?? throw HttpException::notFound('Order item not found');
        return self::lineEligibility(
            $item['order_status'],
            $item['delivered_at'],
            $item['quantity'],
            $this->returns->returnedQuantityForItem($orderItemId),
            $now,
            $this->windowDays
        );
    }

    /**
     * Crée une demande de retour ('requested', refunded_at NULL).
     * @return array<string, mixed> le retour créé (montants {"amount","currency","formatted"})
     * @throws ValidationException 422 (champ invalide, commande non livrée, délai dépassé, quantité trop grande)
     * @throws HttpException 404 (ligne d'un autre client ou inexistante)
     */
    public function request(int $customerId, mixed $orderItemId, mixed $quantity, mixed $reason, DateTimeImmutable $now): array
    {
        $v = Validator::make(
            ['order_item_id' => $orderItemId, 'quantity' => $quantity, 'reason' => $reason],
            [
                'order_item_id' => 'required|int|min:1',
                'quantity' => 'required|int|min:1',
                'reason' => 'required|in:' . implode(',', OrderReturn::REASONS),
            ]
        );
        $fields = $v->firstErrors();
        if (isset($fields['reason'])) {
            $fields['reason'] = 'Please choose a reason for the return.';
        }
        if ($fields !== []) {
            throw new ValidationException($fields);
        }
        $data = $v->validated();
        $itemId = (int) $data['order_item_id'];
        $qty = (int) $data['quantity'];

        return ($this->db ?? Database::instance())->transaction(function () use ($customerId, $itemId, $qty, $data, $now): array {
            // Verrou sur la ligne : une seconde demande simultanée attend ici, puis relit les retours validés
            $item = $this->returns->lockItemForUpdate($itemId, $customerId) ?? throw HttpException::notFound('Order item not found');
            $returned = $this->returns->returnedQuantityForItem($itemId, true);
            $refunded = $this->returns->refundedAmountForItem($itemId, true);

            $state = self::lineEligibility($item['order_status'], $item['delivered_at'], $item['quantity'], $returned, $now, $this->windowDays);
            if (!$state['eligible']) {
                throw new ValidationException(['order_item_id' => (string) $state['reason']], 'Return not possible');
            }
            if ($qty > $state['returnable_quantity']) {
                $max = $state['returnable_quantity'];
                throw new ValidationException(['quantity' => "You can return at most {$max} unit" . ($max > 1 ? 's' : '') . ' of this item.']);
            }

            $net = $item['quantity'] * $item['unit_price'] - $item['discount_amount'];
            $refund = self::computeRefund($net, $item['quantity'], $qty, $refunded, $returned);
            $id = $this->returns->create($itemId, $qty, (string) $data['reason'], $refund);

            return [
                'id' => $id,
                'order_item_id' => $itemId,
                'order_id' => $item['order_id'],
                'quantity' => $qty,
                'reason' => (string) $data['reason'],
                'status' => 'requested',
                'refund' => CatalogService::money($refund, $item['currency']),
            ];
        });
    }

    /**
     * Retours du client, les plus récents d'abord.
     * @return array{items:list<array<string, mixed>>, meta:array{page:int, per_page:int, total:int, pages:int}}
     */
    public function listForCustomer(int $customerId, mixed $page): array
    {
        $page = self::page($page);
        $result = $this->returns->listByCustomer($customerId, $page, self::PER_PAGE);
        return [
            'items' => array_map([self::class, 'present'], $result['items']),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'total' => $result['total'], 'pages' => (int) ceil($result['total'] / self::PER_PAGE)],
        ];
    }

    /** Nombre de retours en cours (requested, approved, received). */
    public function openCount(int $customerId): int
    {
        return $this->returns->countOpenForCustomer($customerId);
    }

    /**
     * Retour pour l'affichage : dates ISO 8601 UTC, montant formaté.
     * @param array<string, mixed> $r ligne de OrderReturn
     * @return array<string, mixed>
     */
    public static function present(array $r): array
    {
        return [
            'id' => $r['id'],
            'order_id' => $r['order_id'],
            'order_number' => OrderService::number($r['order_id']),
            'order_item_id' => $r['order_item_id'],
            'product' => ['id' => $r['product_id'], 'name' => $r['name'], 'slug' => $r['slug'], 'size' => $r['size'], 'color' => $r['color']],
            'quantity' => $r['quantity'],
            'reason' => $r['reason'],
            'status' => $r['status'],
            'refund' => CatalogService::money($r['refund_amount'], $r['currency']),
            'requested_at' => Clock::iso($r['requested_at']),
            'refunded_at' => Clock::iso($r['refunded_at']),
        ];
    }

    /** Numéro de page : entier >= 1, sinon 1. */
    public static function page(mixed $page): int
    {
        $n = filter_var($page, FILTER_VALIDATE_INT);
        return $n === false || $n < 1 ? 1 : min($n, 100000);
    }
}
