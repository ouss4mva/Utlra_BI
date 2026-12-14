<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Expéditions (table shipments) : au plus une par commande. Dates en UTC.
 * L'espace client les lit ; l'admin (prompt 7) les crée et les fait avancer.
 */
final class Shipment extends Model
{
    public const STATUSES = ['preparing', 'in_transit', 'delivered', 'lost'];

    /** @return array{carrier:string, tracking_number:?string, status:string, shipped_at:?string, delivered_at:?string}|null */
    public function findByOrder(int $orderId): ?array
    {
        $row = $this->fetchOne(
            'SELECT carrier, tracking_number, status AS shipment_status, shipped_at, delivered_at
               FROM shipments WHERE order_id = :id',
            ['id' => $orderId]
        );
        return $row === null ? null : self::map($row);
    }

    /**
     * Création (scripts de test ; l'admin la réutilisera). Dates "AAAA-MM-JJ HH:MM:SS" en UTC ou null.
     * updated_at est géré par la base.
     */
    public function create(int $orderId, string $carrier, ?string $tracking, string $status, ?string $shippedAt, ?string $deliveredAt): int
    {
        $this->execute(
            'INSERT INTO shipments (order_id, carrier, tracking_number, status, shipped_at, delivered_at)
             VALUES (:order_id, :carrier, :tracking, :status, :shipped_at, :delivered_at)',
            [
                'order_id' => $orderId, 'carrier' => $carrier, 'tracking' => $tracking, 'status' => $status,
                'shipped_at' => $shippedAt, 'delivered_at' => $deliveredAt,
            ]
        );
        return $this->db->lastInsertId();
    }

    /**
     * Livraison : statut 'delivered', delivered_at = maintenant, jamais avant shipped_at (GREATEST).
     * UPDATE conditionnel (expédition en cours) : true si la ligne a changé.
     */
    public function markDelivered(int $orderId, string $now): bool
    {
        return $this->execute(
            "UPDATE shipments SET status = 'delivered', delivered_at = GREATEST(:now, shipped_at)
              WHERE order_id = :id AND status IN ('preparing', 'in_transit') AND shipped_at IS NOT NULL",
            ['now' => $now, 'id' => $orderId]
        ) === 1;
    }

    /** Nombre d'expéditions d'une commande (test de concurrence : jamais plus d'une). */
    public function countByOrder(int $orderId): int
    {
        return (int) $this->fetchValue('SELECT COUNT(*) FROM shipments WHERE order_id = :id', ['id' => $orderId]);
    }

    /**
     * Ligne SQL -> tableau (aussi utilisé par Order, qui joint shipments avec les mêmes alias).
     * @param array<string, mixed> $r colonnes carrier, tracking_number, shipment_status, shipped_at, delivered_at
     * @return array{carrier:string, tracking_number:?string, status:string, shipped_at:?string, delivered_at:?string}
     */
    public static function map(array $r): array
    {
        return [
            'carrier' => (string) $r['carrier'],
            'tracking_number' => $r['tracking_number'] === null ? null : (string) $r['tracking_number'],
            'status' => (string) $r['shipment_status'],
            'shipped_at' => $r['shipped_at'] === null ? null : (string) $r['shipped_at'],
            'delivered_at' => $r['delivered_at'] === null ? null : (string) $r['delivered_at'],
        ];
    }
}
