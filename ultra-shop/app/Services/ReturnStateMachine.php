<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Cycle de vie d'un retour (classe pure ; testée par tests/run.php).
 *
 *   requested ──► approved ──► received ──► refunded
 *       └──────► rejected   (un retour rejeté ne compte plus : quantité et remboursement libérés)
 *
 * received : l'article revient en stock, sauf motif 'defect' (article défectueux, non revendable).
 * refunded : refunded_at = maintenant. refund_amount n'est jamais modifié par l'admin ;
 * le statut du paiement de la commande ne change pas (remboursement partiel suivi dans returns).
 */
final class ReturnStateMachine
{
    /** statut => statuts suivants possibles */
    private const TRANSITIONS = [
        'requested' => ['approved', 'rejected'],
        'approved' => ['received'],
        'received' => ['refunded'],
        'refunded' => [],
        'rejected' => [],
    ];

    /** @return list<string> */
    public static function next(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    public static function can(string $from, string $to): bool
    {
        return in_array($to, self::next($from), true);
    }

    /** Le passage à $to remet-il la quantité en stock ? */
    public static function restocks(string $to, string $reason): bool
    {
        return $to === 'received' && $reason !== 'defect';
    }
}
