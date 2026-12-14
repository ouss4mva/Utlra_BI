<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;

/**
 * Commandes côté administration : liste filtrée, détail, actions de la machine d'état (OrderStateMachine).
 * Chaque action : une transaction, verrou sur la commande (SELECT ... FOR UPDATE), statut revérifié sous le verrou,
 * UPDATE conditionnels. Action répétée ou concurrente : 409. L'admin est passé en paramètre (jamais la session).
 */
final class AdminOrderService
{
    public const PER_PAGE = 20;
    /** Transporteurs si la configuration n'en donne pas (shipping.carriers) */
    public const DEFAULT_CARRIERS = ['Colissimo', 'DHL', 'UPS', 'Royal Mail', 'FedEx'];
    public const TRACKING_PATTERN = '/^[A-Za-z0-9]{6,40}$/';

    public function __construct(
        private readonly Order $orders = new Order(),
        private readonly Payment $payments = new Payment(),
        private readonly Shipment $shipments = new Shipment(),
        private readonly OrderService $orderService = new OrderService(),
        private readonly ?Database $db = null,
    ) {
    }

    /** @return list<string> */
    public static function carriers(): array
    {
        $list = Config::get('shipping.carriers');
        return is_array($list) && $list !== [] ? array_values(array_map('strval', $list)) : self::DEFAULT_CARRIERS;
    }

    /**
     * Recherche "ULT-000123", "ult123" ou "123" -> numéro de commande ; sinon texte cherché dans l'e-mail.
     * @return array{order_id:?int, email:?string}
     */
    public static function parseSearch(mixed $q): array
    {
        $q = is_string($q) ? trim($q) : '';
        if ($q === '') {
            return ['order_id' => null, 'email' => null];
        }
        if (preg_match('/^(?:ULT-?)?0*(\d{1,9})$/i', $q, $m)) {
            return ['order_id' => (int) $m[1], 'email' => null];
        }
        return ['order_id' => null, 'email' => mb_substr($q, 0, 150)];
    }

    /**
     * Liste : filtres status, from, to (AAAA-MM-JJ), q (numéro ou e-mail) ; 20 par page.
     * @param array<string, mixed> $query
     * @return array{items:list<array<string, mixed>>, meta:array<string, mixed>}
     * @throws ValidationException 422 filtre invalide
     */
    public function list(array $query): array
    {
        $errors = [];
        $status = self::optionalString($query['status'] ?? null);
        if ($status !== null && !in_array($status, Order::STATUSES, true)) {
            $errors['status'] = 'Unknown order status.';
        }
        $from = self::optionalString($query['from'] ?? null);
        $to = self::optionalString($query['to'] ?? null);
        foreach (['from' => $from, 'to' => $to] as $key => $date) {
            if ($date !== null && !self::isDate($date)) {
                $errors[$key] = 'Must be a date (YYYY-MM-DD).';
            }
        }
        if ($errors === [] && $from !== null && $to !== null && $from > $to) {
            $errors['to'] = 'Must be on or after the start date.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $page = ReturnService::page($query['page'] ?? null);
        $search = self::parseSearch($query['q'] ?? null);
        $result = $this->orders->adminList(
            ['status' => $status, 'from' => $from, 'to' => $to] + $search,
            $page,
            self::PER_PAGE
        );
        $items = array_map(static fn (array $o): array => [
            'id' => $o['id'],
            'number' => OrderService::number($o['id']),
            'ordered_at' => Clock::iso($o['ordered_at']),
            'status' => $o['status'],
            'currency' => $o['currency'],
            'total' => CatalogService::money($o['total'], $o['currency']),
            'item_count' => $o['item_count'],
            'customer' => $o['customer'],
            'payment' => $o['payment'],
        ], $result['items']);
        return [
            'items' => $items,
            'meta' => [
                'page' => $page, 'per_page' => self::PER_PAGE, 'total' => $result['total'],
                'pages' => (int) ceil($result['total'] / self::PER_PAGE),
            ],
        ];
    }

    /**
     * Détail en 3 requêtes (commande + paiement + expédition + client, lignes, retours) et les seules actions permises.
     * @throws HttpException 404
     */
    public function detail(int $orderId): array
    {
        $data = $this->orders->findForAdmin($orderId) ?? throw HttpException::notFound('Order not found');
        $order = $data['order'];
        $payment = $order['payment'] === null ? null : ['method' => $order['payment']['method'], 'status' => $order['payment']['status']];
        return OrderService::format($data) + [
            'customer' => $order['customer'],
            'fx_rate_to_eur' => $order['fx_rate_to_eur'],
            'device' => $order['device'],
            'utm' => ['source' => $order['utm_source'], 'medium' => $order['utm_medium'], 'campaign' => $order['utm_campaign']],
            'allowed_actions' => OrderStateMachine::allowedActions($order['status'], $payment),
            'carriers' => self::carriers(),
        ];
    }

    /**
     * Exécute une action (mark_paid, ship, deliver, cancel) et renvoie le détail à jour.
     * @param array<string, mixed> $params ship : carrier, tracking_number
     * @throws ValidationException 422 (action ou paramètres invalides), 409 (action impossible dans l'état actuel)
     * @throws HttpException 404
     */
    public function action(int $orderId, mixed $action, array $params, int $adminId): array
    {
        $action = is_string($action) ? trim($action) : '';
        if (!in_array($action, OrderStateMachine::ACTIONS, true)) {
            throw new ValidationException(['action' => 'Unknown action.']);
        }
        $shipping = $action === 'ship' ? self::validateShipping($params) : null;

        $result = match ($action) {
            'cancel' => $this->cancel($orderId),
            default => $this->db()->transaction(function () use ($orderId, $action, $shipping): array {
                $order = $this->orders->lockForTransition($orderId) ?? throw HttpException::notFound('Order not found');
                self::assertAllowed($order, $action);
                $now = Clock::now()->format('Y-m-d H:i:s');
                $to = (string) OrderStateMachine::target($order['status'], $action);
                if (!$this->orders->updateStatusIfCurrent($orderId, $order['status'], $to)) {
                    throw self::conflict('The order changed in the meantime. Reload and try again.');
                }
                $after = ['status' => $to];
                if ($action === 'mark_paid') {
                    $this->payments->updateIfStatus($orderId, 'pending', 'paid', true) || throw self::conflict('The payment is no longer pending.');
                    $after['payment'] = 'paid';
                } elseif ($action === 'ship') {
                    if ($order['shipment'] !== null) {
                        throw self::conflict('This order already has a shipment.');
                    }
                    $this->shipments->create($orderId, $shipping['carrier'], $shipping['tracking_number'], 'in_transit', $now, null);
                    $after += ['carrier' => $shipping['carrier'], 'tracking_number' => $shipping['tracking_number']];
                } elseif ($action === 'deliver') {
                    $this->shipments->markDelivered($orderId, $now) || throw self::conflict('The shipment is missing or already delivered.');
                    $after['shipment'] = 'delivered';
                }
                return ['before' => ['status' => $order['status'], 'payment' => $order['payment']['status'] ?? null], 'after' => $after];
            }),
        };

        AuditLog::record($adminId, "order.{$action}", 'order', $orderId, $result['before'], $result['after']);
        return $this->detail($orderId);
    }

    /** Annulation par l'admin : commune avec le client et le paiement refusé (OrderService::cancel). */
    private function cancel(int $orderId): array
    {
        $done = $this->orderService->cancel($orderId, ['pending', 'paid']);
        if ($done === null) {
            // Rien n'a changé : on dit pourquoi (commande absente ou déjà dans un autre état)
            $order = $this->orders->findById($orderId) ?? throw HttpException::notFound('Order not found');
            throw self::conflict("This action is not possible on a {$order['status']} order.");
        }
        return [
            'before' => ['status' => $done['from'], 'payment' => $done['payment_from']],
            'after' => ['status' => 'cancelled', 'payment' => $done['payment_to'] ?? $done['payment_from'], 'restocked_units' => $done['restocked']],
        ];
    }

    /** @param array<string, mixed> $order ligne verrouillée (Order::lockForTransition) */
    private static function assertAllowed(array $order, string $action): void
    {
        $refusal = OrderStateMachine::refusal($order['status'], $order['payment'], $action);
        if ($refusal !== null) {
            throw self::conflict($refusal);
        }
    }

    /**
     * Expédition : transporteur de la liste, numéro de suivi de 6 à 40 lettres ou chiffres.
     * @return array{carrier:string, tracking_number:string}
     */
    public static function validateShipping(array $params): array
    {
        $carrier = is_string($params['carrier'] ?? null) ? trim($params['carrier']) : '';
        $tracking = is_string($params['tracking_number'] ?? null) ? strtoupper(trim($params['tracking_number'])) : '';
        $errors = [];
        if (!in_array($carrier, self::carriers(), true)) {
            $errors['carrier'] = 'Choose a carrier from the list.';
        }
        if (!preg_match(self::TRACKING_PATTERN, $tracking)) {
            $errors['tracking_number'] = 'Tracking number: 6 to 40 letters or digits, no spaces.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return ['carrier' => $carrier, 'tracking_number' => $tracking];
    }

    private static function conflict(string $message): ValidationException
    {
        return new ValidationException(['action' => $message], $message, 409);
    }

    private static function optionalString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function isDate(string $value): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }

    private function db(): Database
    {
        return $this->db ?? Database::instance();
    }
}
