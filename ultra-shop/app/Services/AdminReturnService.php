<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\OrderReturn;
use App\Models\ProductVariant;

/**
 * Retours côté administration : liste filtrable et transitions (ReturnStateMachine).
 * received remet la quantité en stock (sauf motif 'defect'), refunded date le remboursement.
 * refund_amount n'est jamais modifié ; le statut du paiement de la commande ne change pas.
 */
final class AdminReturnService
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly OrderReturn $returns = new OrderReturn(),
        private readonly ProductVariant $variants = new ProductVariant(),
        private readonly ?Database $db = null,
    ) {
    }

    /**
     * Filtres : status, reason, q (numéro de commande ou e-mail) ; 20 par page, à traiter d'abord.
     * @param array<string, mixed> $query
     * @throws ValidationException 422 filtre inconnu
     */
    public function list(array $query): array
    {
        $status = is_string($query['status'] ?? null) && $query['status'] !== '' ? $query['status'] : null;
        $reason = is_string($query['reason'] ?? null) && $query['reason'] !== '' ? $query['reason'] : null;
        $errors = [];
        if ($status !== null && !in_array($status, OrderReturn::STATUSES, true)) {
            $errors['status'] = 'Unknown return status.';
        }
        if ($reason !== null && !in_array($reason, OrderReturn::REASONS, true)) {
            $errors['reason'] = 'Unknown reason.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $page = ReturnService::page($query['page'] ?? null);
        $result = $this->returns->adminList(
            ['status' => $status, 'reason' => $reason] + AdminOrderService::parseSearch($query['q'] ?? null),
            $page,
            self::PER_PAGE
        );
        return [
            'items' => array_map([self::class, 'present'], $result['items']),
            'meta' => [
                'page' => $page, 'per_page' => self::PER_PAGE, 'total' => $result['total'],
                'pages' => (int) ceil($result['total'] / self::PER_PAGE),
            ],
        ];
    }

    /**
     * Passe un retour à $newStatus. Transaction : verrou sur le retour, statut revérifié, UPDATE conditionnel ;
     * à 'received' (hors défaut) : verrou sur la variante puis stock + quantité.
     * @throws ValidationException 422 statut inconnu, 409 transition impossible (ou déjà faite)
     * @throws HttpException 404
     */
    public function transition(int $returnId, mixed $newStatus, int $adminId): array
    {
        $to = is_string($newStatus) ? trim($newStatus) : '';
        if (!in_array($to, OrderReturn::STATUSES, true)) {
            throw new ValidationException(['status' => 'Unknown return status.']);
        }

        $change = ($this->db ?? Database::instance())->transaction(function () use ($returnId, $to): array {
            $ret = $this->returns->lockById($returnId) ?? throw HttpException::notFound('Return not found');
            if (!ReturnStateMachine::can($ret['status'], $to)) {
                $message = "A {$ret['status']} return cannot become {$to}.";
                throw new ValidationException(['status' => $message], $message, 409);
            }
            $refundedAt = $to === 'refunded' ? Clock::now()->format('Y-m-d H:i:s') : null;
            if (!$this->returns->updateStatusIfCurrent($returnId, $ret['status'], $to, $refundedAt)) {
                throw new ValidationException(['status' => 'The return changed in the meantime.'], 'The return changed in the meantime.', 409);
            }
            $restocked = 0;
            if (ReturnStateMachine::restocks($to, $ret['reason'])) {
                $this->variants->lockForUpdate([$ret['variant_id']]);
                if ($this->variants->adjustStock($ret['variant_id'], $ret['quantity'])) {
                    $restocked = $ret['quantity'];
                }
            }
            return ['from' => $ret['status'], 'restocked' => $restocked, 'variant_id' => $ret['variant_id'], 'order_id' => $ret['order_id']];
        });

        AuditLog::record($adminId, 'return.transition', 'return', $returnId, ['status' => $change['from']], [
            'status' => $to, 'restocked_units' => $change['restocked'], 'variant_id' => $change['variant_id'], 'order_id' => $change['order_id'],
        ]);
        $return = self::present((array) $this->returns->findForAdmin($returnId));
        return $return + ['restocked' => $change['restocked']];
    }

    /** @param array<string, mixed> $r ligne de OrderReturn::adminList / findForAdmin */
    public static function present(array $r): array
    {
        return [
            'id' => $r['id'],
            'order_id' => $r['order_id'],
            'order_number' => OrderService::number($r['order_id']),
            'order_status' => $r['order_status'],
            'order_item_id' => $r['order_item_id'],
            'customer' => $r['customer'],
            'product' => ['id' => $r['product_id'], 'name' => $r['name'], 'slug' => $r['slug'], 'sku' => $r['sku'], 'size' => $r['size'], 'color' => $r['color']],
            'quantity' => $r['quantity'],
            'reason' => $r['reason'],
            'status' => $r['status'],
            'refund' => CatalogService::money($r['refund_amount'], $r['currency']),
            'requested_at' => Clock::iso($r['requested_at']),
            'refunded_at' => Clock::iso($r['refunded_at']),
            'restocks_on_receipt' => $r['reason'] !== 'defect',
            'allowed_transitions' => ReturnStateMachine::next($r['status']),
        ];
    }
}
