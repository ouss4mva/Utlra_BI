<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Codes promo (table coupons). Lecture seule ici : times_used n'augmente qu'à la commande.
 */
final class Coupon extends Model
{
    /**
     * Coupon par code : espaces retirés, majuscules (" welcome 10 " -> "WELCOME10").
     * @return array{id:int, code:string, discount_percent:string, start_date:?string, end_date:?string,
     *               max_uses:?int, times_used:int, utm_campaign:?string, is_active:bool}|null
     */
    public function findByCode(string $code): ?array
    {
        $code = self::normalizeCode($code);
        if ($code === '' || strlen($code) > 30) {
            return null;
        }
        $row = $this->fetchOne(
            'SELECT coupon_id, code, discount_percent, start_date, end_date, max_uses, times_used, utm_campaign, is_active
               FROM coupons
              WHERE code = :code',
            ['code' => $code]
        );
        return $row === null ? null : self::map($row);
    }

    /** @return array{id:int, code:string, discount_percent:string, start_date:?string, end_date:?string,
     *                max_uses:?int, times_used:int, utm_campaign:?string, is_active:bool} */
    private static function map(array $row): array
    {
        return [
            'id' => (int) $row['coupon_id'],
            'code' => (string) $row['code'],
            'discount_percent' => (string) $row['discount_percent'],
            'start_date' => $row['start_date'] === null ? null : (string) $row['start_date'],
            'end_date' => $row['end_date'] === null ? null : (string) $row['end_date'],
            'max_uses' => $row['max_uses'] === null ? null : (int) $row['max_uses'],
            'times_used' => (int) $row['times_used'],
            'utm_campaign' => $row['utm_campaign'] === null ? null : (string) $row['utm_campaign'],
            'is_active' => (int) $row['is_active'] === 1,
        ];
    }

    /** Verrouille la ligne du coupon (SELECT ... FOR UPDATE, dans une transaction). Même forme que findByCode. */
    public function lockById(int $couponId): ?array
    {
        $row = $this->fetchOne(
            'SELECT coupon_id, code, discount_percent, start_date, end_date, max_uses, times_used, utm_campaign, is_active
               FROM coupons
              WHERE coupon_id = :id
                FOR UPDATE',
            ['id' => $couponId]
        );
        return $row === null ? null : self::map($row);
    }

    /** +1 utilisation, seulement si max_uses n'est pas atteint : true si la ligne a changé. */
    public function incrementUsed(int $couponId): bool
    {
        return $this->execute(
            'UPDATE coupons SET times_used = times_used + 1
              WHERE coupon_id = :id AND (max_uses IS NULL OR times_used < max_uses)',
            ['id' => $couponId]
        ) === 1;
    }

    /** −1 utilisation (commande annulée), jamais sous 0. */
    public function decrementUsed(int $couponId): bool
    {
        return $this->execute(
            'UPDATE coupons SET times_used = times_used - 1 WHERE coupon_id = :id AND times_used > 0',
            ['id' => $couponId]
        ) === 1;
    }

    /** Tous les blancs retirés (espaces, tabulations), puis majuscules. */
    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', $code));
    }
}
