<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Money;

/**
 * Commandes (table orders). Dates en UTC (session MySQL en UTC). order_datetime, created_at et updated_at sont gérés par la base :
 * aucune méthode d'écriture ne les renseigne.
 */
final class Order extends Model
{
    public const STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];

    /**
     * @param array{customer_id:int, coupon_id:?int, ship_city_id:int, currency_code:string, fx_rate_to_eur:string,
     *              device:string, utm_source:?string, utm_medium:?string, utm_campaign:?string,
     *              ship_address:string, ship_postal_code:string, shipping_fee:int, total_amount:int} $data
     *        montants en centimes, taux en texte décimal ("1.170000")
     */
    public function create(array $data): int
    {
        $this->execute(
            "INSERT INTO orders (customer_id, coupon_id, ship_city_id, currency_code, status, fx_rate_to_eur, device,
                                 utm_source, utm_medium, utm_campaign, ship_address, ship_postal_code,
                                 shipping_fee, total_amount)
             VALUES (:customer_id, :coupon_id, :ship_city_id, :currency_code, 'pending', :fx_rate_to_eur, :device,
                     :utm_source, :utm_medium, :utm_campaign, :ship_address, :ship_postal_code,
                     :shipping_fee, :total_amount)",
            [
                'customer_id' => $data['customer_id'],
                'coupon_id' => $data['coupon_id'],
                'ship_city_id' => $data['ship_city_id'],
                'currency_code' => $data['currency_code'],
                'fx_rate_to_eur' => $data['fx_rate_to_eur'],
                'device' => $data['device'],
                'utm_source' => $data['utm_source'],
                'utm_medium' => $data['utm_medium'],
                'utm_campaign' => $data['utm_campaign'],
                'ship_address' => $data['ship_address'],
                'ship_postal_code' => $data['ship_postal_code'],
                'shipping_fee' => Money::fromCents($data['shipping_fee']),
                'total_amount' => Money::fromCents($data['total_amount']),
            ]
        );
        return $this->db->lastInsertId();
    }

    /** Commande seule (services : paiement, annulation). @return array<string, mixed>|null voir map() */
    public function findById(int $orderId): ?array
    {
        $row = $this->fetchOne(self::SELECT_DETAIL . ' WHERE o.order_id = :id', ['id' => $orderId]);
        return $row === null ? null : self::map($row);
    }

    /** Commande d'un client donné : null si elle n'existe pas OU appartient à un autre client. */
    public function findByIdForCustomer(int $orderId, int $customerId): ?array
    {
        $row = $this->fetchOne(
            self::SELECT_DETAIL . ' WHERE o.order_id = :id AND o.customer_id = :customer_id',
            ['id' => $orderId, 'customer_id' => $customerId]
        );
        return $row === null ? null : self::map($row);
    }

    /**
     * Commandes d'un client, les plus récentes d'abord, avec le nombre d'articles. Deux requêtes (total + page).
     * @return array{items:list<array{id:int, ordered_at:string, status:string, currency:string, total:int,
     *               item_count:int, payment_method:?string, payment_status:?string}>, total:int}
     */
    public function listByCustomer(int $customerId, ?string $status, int $page, int $perPage): array
    {
        $where = 'o.customer_id = :customer_id';
        $params = ['customer_id' => $customerId];
        if ($status !== null) {
            $where .= ' AND o.status = :status';
            $params['status'] = $status;
        }
        $total = (int) $this->fetchValue("SELECT COUNT(*) FROM orders o WHERE {$where}", $params);
        $rows = $this->fetchAll(
            "SELECT o.order_id, o.order_datetime, o.status, o.currency_code, o.total_amount,
                    pay.method AS payment_method, pay.status AS payment_status,
                    (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
               FROM orders o
               LEFT JOIN payments pay ON pay.order_id = o.order_id
              WHERE {$where}
              ORDER BY o.order_datetime DESC, o.order_id DESC
              LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage]
        );
        return [
            'items' => array_map(static fn (array $r): array => [
                'id' => (int) $r['order_id'],
                'ordered_at' => (string) $r['order_datetime'],
                'status' => (string) $r['status'],
                'currency' => (string) $r['currency_code'],
                'total' => Money::toCents((string) $r['total_amount']),
                'item_count' => (int) $r['item_count'],
                'payment_method' => $r['payment_method'] === null ? null : (string) $r['payment_method'],
                'payment_status' => $r['payment_status'] === null ? null : (string) $r['payment_status'],
            ], $rows),
            'total' => $total,
        ];
    }

    /**
     * Commande complète d'un client : commande + paiement + expédition (1 requête), lignes avec quantités déjà
     * retournées (1 requête), retours (1 requête). Nombre de requêtes fixe, jamais de requête dans une boucle.
     * null si la commande n'existe pas OU appartient à un autre client.
     * @return array{order:array<string, mixed>, items:list<array<string, mixed>>, returns:list<array<string, mixed>>}|null
     */
    public function findForCustomer(int $orderId, int $customerId): ?array
    {
        $order = $this->findByIdForCustomer($orderId, $customerId);
        if ($order === null) {
            return null;
        }
        return [
            'order' => $order,
            'items' => (new OrderItem($this->db))->listByOrder($orderId),
            'returns' => (new OrderReturn($this->db))->listByOrder($orderId),
        ];
    }

    /**
     * Commande complète pour l'admin, quel que soit le client : commande (1 requête), lignes (1), retours (1).
     * @return array{order:array<string, mixed>, items:list<array<string, mixed>>, returns:list<array<string, mixed>>}|null
     */
    public function findForAdmin(int $orderId): ?array
    {
        $order = $this->findById($orderId);
        if ($order === null) {
            return null;
        }
        return [
            'order' => $order,
            'items' => (new OrderItem($this->db))->listByOrder($orderId),
            'returns' => (new OrderReturn($this->db))->listByOrder($orderId),
        ];
    }

    /**
     * Verrouille la commande, son paiement et son expédition (SELECT ... FOR UPDATE, dans une transaction) :
     * le statut lu ici est le dernier validé, et aucune autre transition ne peut s'intercaler.
     * @return array{id:int, status:string, coupon_id:?int, payment:?array{method:string, status:string},
     *               shipment:?array{status:string, shipped_at:?string}}|null
     */
    public function lockForTransition(int $orderId): ?array
    {
        $r = $this->fetchOne(
            'SELECT o.order_id, o.status, o.coupon_id, pay.method AS payment_method, pay.status AS payment_status,
                    sh.status AS shipment_status, sh.shipped_at
               FROM orders o
               LEFT JOIN payments pay ON pay.order_id = o.order_id
               LEFT JOIN shipments sh ON sh.order_id = o.order_id
              WHERE o.order_id = :id
                FOR UPDATE',
            ['id' => $orderId]
        );
        return $r === null ? null : [
            'id' => (int) $r['order_id'],
            'status' => (string) $r['status'],
            'coupon_id' => $r['coupon_id'] === null ? null : (int) $r['coupon_id'],
            'payment' => $r['payment_method'] === null ? null : ['method' => (string) $r['payment_method'], 'status' => (string) $r['payment_status']],
            'shipment' => $r['shipment_status'] === null ? null : [
                'status' => (string) $r['shipment_status'],
                'shipped_at' => $r['shipped_at'] === null ? null : (string) $r['shipped_at'],
            ],
        ];
    }

    /**
     * Liste admin, les plus récentes d'abord. Deux requêtes (total + page).
     * Filtres (déjà nettoyés par le service) : status, from / to (AAAA-MM-JJ, inclus, UTC), order_id (recherche
     * par numéro), email (recherche "contient" dans l'e-mail du client).
     * @param array{status?:?string, from?:?string, to?:?string, order_id?:?int, email?:?string} $f
     * @return array{items:list<array<string, mixed>>, total:int}
     */
    public function adminList(array $f, int $page, int $perPage): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($f['status'] ?? null) !== null) {
            $where[] = 'o.status = :status';
            $params['status'] = $f['status'];
        }
        if (($f['from'] ?? null) !== null) {
            $where[] = 'o.order_datetime >= :from';
            $params['from'] = $f['from'] . ' 00:00:00';
        }
        if (($f['to'] ?? null) !== null) {
            $where[] = 'o.order_datetime < DATE_ADD(:to, INTERVAL 1 DAY)';
            $params['to'] = $f['to'];
        }
        if (($f['order_id'] ?? null) !== null) {
            $where[] = 'o.order_id = :order_id';
            $params['order_id'] = $f['order_id'];
        }
        if (($f['email'] ?? null) !== null) {
            $where[] = "cu.email LIKE :email ESCAPE '!'";
            $params['email'] = self::likeContains($f['email']);
        }
        $sql = implode(' AND ', $where);
        $total = (int) $this->fetchValue(
            "SELECT COUNT(*) FROM orders o JOIN customers cu ON cu.customer_id = o.customer_id WHERE {$sql}",
            $params
        );
        $rows = $this->fetchAll(
            "SELECT o.order_id, o.order_datetime, o.status, o.currency_code, o.total_amount,
                    cu.customer_id, cu.first_name, cu.last_name, cu.email,
                    pay.method AS payment_method, pay.status AS payment_status,
                    (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
               FROM orders o
               JOIN customers cu ON cu.customer_id = o.customer_id
               LEFT JOIN payments pay ON pay.order_id = o.order_id
              WHERE {$sql}
              ORDER BY o.order_datetime DESC, o.order_id DESC
              LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage]
        );
        return [
            'items' => array_map(static fn (array $r): array => [
                'id' => (int) $r['order_id'],
                'ordered_at' => (string) $r['order_datetime'],
                'status' => (string) $r['status'],
                'currency' => (string) $r['currency_code'],
                'total' => Money::toCents((string) $r['total_amount']),
                'item_count' => (int) $r['item_count'],
                'customer' => ['id' => (int) $r['customer_id'], 'name' => $r['first_name'] . ' ' . $r['last_name'], 'email' => (string) $r['email']],
                'payment' => $r['payment_method'] === null ? null : ['method' => (string) $r['payment_method'], 'status' => (string) $r['payment_status']],
            ], $rows),
            'total' => $total,
        ];
    }

    /** Changement de statut seulement depuis $from (UPDATE conditionnel) : true si la ligne a changé. */
    public function updateStatusIfCurrent(int $orderId, string $from, string $to): bool
    {
        return $this->execute(
            'UPDATE orders SET status = :to WHERE order_id = :id AND status = :from',
            ['to' => $to, 'id' => $orderId, 'from' => $from]
        ) === 1;
    }

    /** Commandes d'un client (script de test : nettoyage). @return list<int> */
    public function idsForCustomer(int $customerId): array
    {
        return array_map('intval', array_column(
            $this->fetchAll('SELECT order_id FROM orders WHERE customer_id = :id ORDER BY order_id', ['id' => $customerId]),
            'order_id'
        ));
    }

    /** Suppression (scripts de test seulement) : lignes et paiement partent en cascade. @param list<int> $ids */
    public function deleteByIds(array $ids): int
    {
        [$in, $params] = self::inList($ids, 'o');
        return $in === null ? 0 : $this->execute("DELETE FROM orders WHERE order_id IN ({$in})", $params);
    }

    private const SELECT_DETAIL = '
        SELECT o.order_id, o.customer_id, cu.first_name, cu.last_name, cu.email, o.coupon_id, cp.code AS coupon_code, o.ship_city_id, ci.name AS city_name,
               co.iso_code AS country_iso, co.name AS country_name, o.currency_code, o.order_datetime, o.status,
               o.fx_rate_to_eur, o.device, o.utm_source, o.utm_medium, o.utm_campaign,
               o.ship_address, o.ship_postal_code, o.shipping_fee, o.total_amount,
               pay.method AS payment_method, pay.status AS payment_status, pay.amount AS payment_amount, pay.paid_at,
               sh.carrier, sh.tracking_number, sh.status AS shipment_status, sh.shipped_at, sh.delivered_at
          FROM orders o
          JOIN customers cu ON cu.customer_id = o.customer_id
          JOIN cities ci ON ci.city_id = o.ship_city_id
          JOIN countries co ON co.country_id = ci.country_id
          LEFT JOIN coupons cp ON cp.coupon_id = o.coupon_id
          LEFT JOIN payments pay ON pay.order_id = o.order_id
          LEFT JOIN shipments sh ON sh.order_id = o.order_id';

    /** @return array<string, mixed> montants en centimes */
    private static function map(array $r): array
    {
        return [
            'id' => (int) $r['order_id'],
            'customer_id' => (int) $r['customer_id'],
            // Pour l'admin seulement : OrderService::format ne renvoie jamais ce bloc au client
            'customer' => ['id' => (int) $r['customer_id'], 'first_name' => (string) $r['first_name'],
                           'last_name' => (string) $r['last_name'], 'email' => (string) $r['email']],
            'coupon_id' => $r['coupon_id'] === null ? null : (int) $r['coupon_id'],
            'coupon_code' => $r['coupon_code'] === null ? null : (string) $r['coupon_code'],
            'city_id' => (int) $r['ship_city_id'],
            'city_name' => (string) $r['city_name'],
            'country_iso' => (string) $r['country_iso'],
            'country_name' => (string) $r['country_name'],
            'currency' => (string) $r['currency_code'],
            'ordered_at' => (string) $r['order_datetime'],
            'status' => (string) $r['status'],
            'fx_rate_to_eur' => (string) $r['fx_rate_to_eur'],
            'device' => (string) $r['device'],
            'utm_source' => $r['utm_source'],
            'utm_medium' => $r['utm_medium'],
            'utm_campaign' => $r['utm_campaign'],
            'address' => (string) $r['ship_address'],
            'postal_code' => (string) $r['ship_postal_code'],
            'shipping_fee' => Money::toCents((string) $r['shipping_fee']),
            'total' => Money::toCents((string) $r['total_amount']),
            'payment' => $r['payment_method'] === null ? null : [
                'method' => (string) $r['payment_method'],
                'status' => (string) $r['payment_status'],
                'amount' => Money::toCents((string) $r['payment_amount']),
                'paid_at' => $r['paid_at'] === null ? null : (string) $r['paid_at'],
            ],
            'shipment' => $r['carrier'] === null ? null : Shipment::map($r),
        ];
    }
}
