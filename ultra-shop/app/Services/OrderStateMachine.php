<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Cycle de vie d'une commande (classe pure : ni base, ni session ; testée par tests/run.php).
 *
 *   pending ──mark_paid──► paid ──ship──► shipped ──deliver──► delivered
 *      │                    │
 *      └──────cancel────────┴──► cancelled
 *
 * mark_paid : seulement un paiement 'pending' par virement ou à la livraison (carte et PayPal sont payés en ligne).
 * Paiement à l'annulation : pending -> failed, paid -> refunded (paid_at conservé).
 */
final class OrderStateMachine
{
    public const ACTIONS = ['mark_paid', 'ship', 'deliver', 'cancel'];
    /** Moyens encaissés hors ligne, que l'admin marque payés */
    public const OFFLINE_METHODS = ['bank_transfer', 'cash_on_delivery'];

    /** action => [statut de départ => statut d'arrivée] */
    private const TRANSITIONS = [
        'mark_paid' => ['pending' => 'paid'],
        'ship' => ['paid' => 'shipped'],
        'deliver' => ['shipped' => 'delivered'],
        'cancel' => ['pending' => 'cancelled', 'paid' => 'cancelled'],
    ];

    /** Statut d'arrivée de $action depuis $status (null : transition inexistante). */
    public static function target(string $status, string $action): ?string
    {
        return self::TRANSITIONS[$action][$status] ?? null;
    }

    /**
     * Pourquoi l'action est refusée (null = autorisée).
     * @param array{method:string, status:string}|null $payment
     */
    public static function refusal(string $status, ?array $payment, string $action): ?string
    {
        if (!in_array($action, self::ACTIONS, true)) {
            return 'Unknown action.';
        }
        if (self::target($status, $action) === null) {
            return "This action is not possible on a {$status} order.";
        }
        if ($action === 'mark_paid') {
            if ($payment === null || $payment['status'] !== 'pending') {
                return 'Only a pending payment can be marked as paid.';
            }
            if (!in_array($payment['method'], self::OFFLINE_METHODS, true)) {
                return 'Card and PayPal payments are confirmed online, not by hand.';
            }
        }
        return null;
    }

    /** @param array{method:string, status:string}|null $payment */
    public static function can(string $status, ?array $payment, string $action): bool
    {
        return self::refusal($status, $payment, $action) === null;
    }

    /**
     * Actions possibles, dans l'ordre d'affichage (l'interface ne reçoit que celles-ci).
     * @param array{method:string, status:string}|null $payment
     * @return list<string>
     */
    public static function allowedActions(string $status, ?array $payment): array
    {
        return array_values(array_filter(self::ACTIONS, static fn (string $a): bool => self::can($status, $payment, $a)));
    }

    /** Statut du paiement après une annulation : pending -> failed, paid -> refunded ; sinon inchangé (null). */
    public static function paymentAfterCancel(?string $paymentStatus): ?string
    {
        return match ($paymentStatus) {
            'pending' => 'failed',
            'paid' => 'refunded',
            default => null,
        };
    }
}
