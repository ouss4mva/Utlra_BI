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
        if ($row === null) {
            return null;
        }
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

    /** Tous les blancs retirés (espaces, tabulations), puis majuscules. */
    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', $code));
    }
}
