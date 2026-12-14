<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Retours (table returns ; « Return » est un mot réservé de PHP). Un retour porte sur une ligne de commande.
 * Montants en centimes dans la devise de la commande. requested_at et updated_at sont gérés par la base.
 * Un retour « compte » (quantité, remboursement) tant qu'il n'est pas rejeté.
 */
final class OrderReturn extends Model
{
    public const REASONS = ['size_too_small', 'size_too_large', 'defect', 'not_as_described', 'changed_mind', 'other'];
    public const STATUSES = ['requested', 'approved', 'received', 'refunded', 'rejected'];
    /** Retours en cours (vue d'ensemble de l'espace client) */
    public const OPEN_STATUSES = ['requested', 'approved', 'received'];

    /** Nouveau retour : toujours 'requested', refunded_at NULL. Le client ne change jamais le statut. */
    public function create(int $orderItemId, int $quantity, string $reason, int $refundCents): int
    {
        $this->execute(
            "INSERT INTO returns (order_item_id, quantity, reason, status, refund_amount)
             VALUES (:item, :quantity, :reason, 'requested', :refund)",
            ['item' => $orderItemId, 'quantity' => $quantity, 'reason' => $reason, 'refund' => Money::fromCents($refundCents)]
        );
        return $this->db->lastInsertId();
    }

    /**
     * Retours d'un client, les plus récents d'abord (deux requêtes : total + page).
     * @return array{items:list<array<string, mixed>>, total:int}
     */
    public function listByCustomer(int $customerId, int $page, int $perPage): array
    {
        $total = (int) $this->fetchValue(
            'SELECT COUNT(*) FROM returns r
               JOIN order_items oi ON oi.order_item_id = r.order_item_id
               JOIN orders o ON o.order_id = oi.order_id
              WHERE o.customer_id = :customer_id',
            ['customer_id' => $customerId]
        );
        $rows = $this->fetchAll(
            self::SELECT . ' WHERE o.customer_id = :customer_id
              ORDER BY r.requested_at DESC, r.return_id DESC
              LIMIT :limit OFFSET :offset',
            ['customer_id' => $customerId, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage]
        );
        return ['items' => array_map([self::class, 'map'], $rows), 'total' => $total];
    }

    /** Retours d'une commande (détail de commande), en une requête. @return list<array<string, mixed>> */
    public function listByOrder(int $orderId): array
    {
        return array_map([self::class, 'map'], $this->fetchAll(
            self::SELECT . ' WHERE oi.order_id = :order_id ORDER BY r.requested_at, r.return_id',
            ['order_id' => $orderId]
        ));
    }

    /** Nombre de retours en cours (requested, approved, received) d'un client. */
    public function countOpenForCustomer(int $customerId): int
    {
        return (int) $this->fetchValue(
            "SELECT COUNT(*) FROM returns r
               JOIN order_items oi ON oi.order_item_id = r.order_item_id
               JOIN orders o ON o.order_id = oi.order_id
              WHERE o.customer_id = :customer_id AND r.status IN ('requested', 'approved', 'received')",
            ['customer_id' => $customerId]
        );
    }

    /**
     * Quantité déjà retournée d'une ligne (retours non rejetés).
     * $forUpdate : lecture verrouillante (dernière version validée), à utiliser dans la transaction de création.
     */
    public function returnedQuantityForItem(int $orderItemId, bool $forUpdate = false): int
    {
        return (int) $this->fetchValue(
            "SELECT COALESCE(SUM(quantity), 0) FROM returns WHERE order_item_id = :item AND status <> 'rejected'"
            . ($forUpdate ? ' FOR UPDATE' : ''),
            ['item' => $orderItemId]
        );
    }

    /** Remboursements déjà demandés sur une ligne (retours non rejetés), en centimes. */
    public function refundedAmountForItem(int $orderItemId, bool $forUpdate = false): int
    {
        return Money::toCents((string) $this->fetchValue(
            "SELECT COALESCE(SUM(refund_amount), 0) FROM returns WHERE order_item_id = :item AND status <> 'rejected'"
            . ($forUpdate ? ' FOR UPDATE' : ''),
            ['item' => $orderItemId]
        ));
    }

    /**
     * Ligne de commande d'un client, VERROUILLÉE (SELECT ... FOR UPDATE) jusqu'à la fin de la transaction :
     * deux demandes de retour simultanées sur la même ligne passent l'une après l'autre.
     * null si la ligne n'existe pas ou appartient à un autre client.
     * @return array<string, mixed>|null voir mapItem()
     */
    public function lockItemForUpdate(int $orderItemId, int $customerId): ?array
    {
        $row = $this->fetchOne(self::SELECT_ITEM . ' FOR UPDATE', ['item' => $orderItemId, 'customer_id' => $customerId]);
        return $row === null ? null : self::mapItem($row);
    }

    /** Même lecture sans verrou (éligibilité affichée). @return array<string, mixed>|null */
    public function findItemForCustomer(int $orderItemId, int $customerId): ?array
    {
        $row = $this->fetchOne(self::SELECT_ITEM, ['item' => $orderItemId, 'customer_id' => $customerId]);
        return $row === null ? null : self::mapItem($row);
    }

    /** Suppression (scripts de test seulement : la clé étrangère n'a pas de cascade). @param list<int> $orderIds */
    public function deleteForOrders(array $orderIds): int
    {
        [$in, $params] = self::inList($orderIds, 'o');
        return $in === null ? 0 : $this->execute(
            "DELETE r FROM returns r JOIN order_items oi ON oi.order_item_id = r.order_item_id WHERE oi.order_id IN ({$in})",
            $params
        );
    }

    /**
     * Verrouille la ligne du retour seule (SELECT ... FOR UPDATE, dans une transaction), puis lit sa variante
     * sans verrou (donnée qui ne change jamais). Ne verrouille ni la ligne de commande ni la commande :
     * la demande de retour du client prend ces verrous dans l'autre sens.
     * @return array{id:int, status:string, reason:string, quantity:int, order_item_id:int, variant_id:int, order_id:int}|null
     */
    public function lockById(int $returnId): ?array
    {
        $r = $this->fetchOne(
            'SELECT return_id, status, reason, quantity, order_item_id FROM returns WHERE return_id = :id FOR UPDATE',
            ['id' => $returnId]
        );
        if ($r === null) {
            return null;
        }
        $item = $this->fetchOne(
            'SELECT variant_id, order_id FROM order_items WHERE order_item_id = :id',
            ['id' => (int) $r['order_item_id']]
        );
        return [
            'id' => (int) $r['return_id'],
            'status' => (string) $r['status'],
            'reason' => (string) $r['reason'],
            'quantity' => (int) $r['quantity'],
            'order_item_id' => (int) $r['order_item_id'],
            'variant_id' => (int) $item['variant_id'],
            'order_id' => (int) $item['order_id'],
        ];
    }

    /**
     * Changement de statut seulement depuis $from (UPDATE conditionnel). refund_amount n'est jamais touché ;
     * refunded_at = maintenant au passage à 'refunded'. true si la ligne a changé.
     */
    public function updateStatusIfCurrent(int $returnId, string $from, string $to, ?string $refundedAt = null): bool
    {
        $sql = $refundedAt !== null
            ? 'UPDATE returns SET status = :to, refunded_at = :refunded_at WHERE return_id = :id AND status = :from'
            : 'UPDATE returns SET status = :to WHERE return_id = :id AND status = :from';
        $params = ['to' => $to, 'id' => $returnId, 'from' => $from];
        if ($refundedAt !== null) {
            $params['refunded_at'] = $refundedAt;
        }
        return $this->execute($sql, $params) === 1;
    }

    /** Un retour avec la commande et le client (réponse de l'admin après une transition). */
    public function findForAdmin(int $returnId): ?array
    {
        $r = $this->fetchOne(self::SELECT_ADMIN . ' WHERE r.return_id = :id', ['id' => $returnId]);
        return $r === null ? null : self::mapAdmin($r);
    }

    /**
     * Liste admin, les plus anciennes demandes d'abord parmi les retours à traiter. Deux requêtes (total + page).
     * @param array{status?:?string, reason?:?string, order_id?:?int, email?:?string} $f
     * @return array{items:list<array<string, mixed>>, total:int}
     */
    public function adminList(array $f, int $page, int $perPage): array
    {
        $where = ['1 = 1'];
        $params = [];
        foreach (['status' => 'r.status', 'reason' => 'r.reason', 'order_id' => 'o.order_id'] as $key => $column) {
            if (($f[$key] ?? null) !== null) {
                $where[] = "{$column} = :{$key}";
                $params[$key] = $f[$key];
            }
        }
        if (($f['email'] ?? null) !== null) {
            $where[] = "cu.email LIKE :email ESCAPE '!'";
            $params['email'] = self::likeContains($f['email']);
        }
        $sql = implode(' AND ', $where);
        $total = (int) $this->fetchValue(
            "SELECT COUNT(*) FROM returns r
               JOIN order_items oi ON oi.order_item_id = r.order_item_id
               JOIN orders o ON o.order_id = oi.order_id
               JOIN customers cu ON cu.customer_id = o.customer_id
              WHERE {$sql}",
            $params
        );
        $rows = $this->fetchAll(
            self::SELECT_ADMIN . " WHERE {$sql}
              ORDER BY FIELD(r.status, 'requested', 'approved', 'received', 'refunded', 'rejected'), r.requested_at, r.return_id
              LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage]
        );
        return ['items' => array_map([self::class, 'mapAdmin'], $rows), 'total' => $total];
    }

    private const SELECT_ADMIN = '
        SELECT r.return_id, r.order_item_id, r.quantity, r.reason, r.status, r.refund_amount, r.requested_at,
               r.refunded_at, oi.order_id, oi.variant_id, o.currency_code, o.status AS order_status,
               v.sku, v.size, v.color, p.product_id, p.name, p.slug,
               cu.customer_id, cu.first_name, cu.last_name, cu.email
          FROM returns r
          JOIN order_items oi ON oi.order_item_id = r.order_item_id
          JOIN orders o ON o.order_id = oi.order_id
          JOIN customers cu ON cu.customer_id = o.customer_id
          JOIN product_variants v ON v.variant_id = oi.variant_id
          JOIN products p ON p.product_id = v.product_id';

    /** @return array<string, mixed> */
    private static function mapAdmin(array $r): array
    {
        return self::map($r) + [
            'variant_id' => (int) $r['variant_id'],
            'sku' => (string) $r['sku'],
            'order_status' => (string) $r['order_status'],
            'customer' => ['id' => (int) $r['customer_id'], 'name' => $r['first_name'] . ' ' . $r['last_name'], 'email' => (string) $r['email']],
        ];
    }

    private const SELECT = '
        SELECT r.return_id, r.order_item_id, r.quantity, r.reason, r.status, r.refund_amount, r.requested_at,
               r.refunded_at, oi.order_id, o.currency_code, v.size, v.color, p.product_id, p.name, p.slug
          FROM returns r
          JOIN order_items oi ON oi.order_item_id = r.order_item_id
          JOIN orders o ON o.order_id = oi.order_id
          JOIN product_variants v ON v.variant_id = oi.variant_id
          JOIN products p ON p.product_id = v.product_id';

    // Ligne + commande + date de livraison ; le filtre customer_id limite au client connecté
    private const SELECT_ITEM = '
        SELECT oi.order_item_id, oi.order_id, oi.quantity, oi.unit_price, oi.discount_amount,
               o.status AS order_status, o.currency_code, sh.delivered_at
          FROM order_items oi
          JOIN orders o ON o.order_id = oi.order_id
          LEFT JOIN shipments sh ON sh.order_id = o.order_id
         WHERE oi.order_item_id = :item AND o.customer_id = :customer_id';

    /** @return array<string, mixed> */
    private static function map(array $r): array
    {
        return [
            'id' => (int) $r['return_id'],
            'order_item_id' => (int) $r['order_item_id'],
            'order_id' => (int) $r['order_id'],
            'currency' => (string) $r['currency_code'],
            'product_id' => (int) $r['product_id'],
            'name' => (string) $r['name'],
            'slug' => (string) $r['slug'],
            'size' => (string) $r['size'],
            'color' => (string) $r['color'],
            'quantity' => (int) $r['quantity'],
            'reason' => (string) $r['reason'],
            'status' => (string) $r['status'],
            'refund_amount' => Money::toCents((string) $r['refund_amount']),
            'requested_at' => (string) $r['requested_at'],
            'refunded_at' => $r['refunded_at'] === null ? null : (string) $r['refunded_at'],
        ];
    }

    /**
     * @return array{order_item_id:int, order_id:int, quantity:int, unit_price:int, discount_amount:int,
     *               order_status:string, currency:string, delivered_at:?string}
     */
    private static function mapItem(array $r): array
    {
        return [
            'order_item_id' => (int) $r['order_item_id'],
            'order_id' => (int) $r['order_id'],
            'quantity' => (int) $r['quantity'],
            'unit_price' => Money::toCents((string) $r['unit_price']),
            'discount_amount' => Money::toCents((string) $r['discount_amount']),
            'order_status' => (string) $r['order_status'],
            'currency' => (string) $r['currency_code'],
            'delivered_at' => $r['delivered_at'] === null ? null : (string) $r['delivered_at'],
        ];
    }
}
