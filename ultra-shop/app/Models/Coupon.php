<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Codes promo (table coupons). times_used ne change qu'à la commande et à l'annulation (jamais par l'admin).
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

    private const SELECT = 'SELECT coupon_id, code, discount_percent, start_date, end_date, max_uses, times_used, utm_campaign, is_active, updated_at FROM coupons';

    /**
     * Tous les codes (admin), avec le nombre de commandes non annulées qui les utilisent. Une requête.
     * @return list<array<string, mixed>> map() + orders, updated_at
     */
    public function listAll(?bool $active = null): array
    {
        $where = $active === null ? '' : ' WHERE c.is_active = :active';
        $rows = $this->fetchAll(
            "SELECT c.coupon_id, c.code, c.discount_percent, c.start_date, c.end_date, c.max_uses, c.times_used,
                    c.utm_campaign, c.is_active, c.updated_at,
                    (SELECT COUNT(*) FROM orders o WHERE o.coupon_id = c.coupon_id AND o.status <> 'cancelled') AS orders
               FROM coupons c{$where}
              ORDER BY c.coupon_id DESC",
            $active === null ? [] : ['active' => $active ? 1 : 0]
        );
        return array_map(static fn (array $r): array => self::map($r) + ['orders' => (int) $r['orders'], 'updated_at' => (string) $r['updated_at']], $rows);
    }

    public function findById(int $couponId): ?array
    {
        $row = $this->fetchOne(self::SELECT . ' WHERE coupon_id = :id', ['id' => $couponId]);
        return $row === null ? null : self::map($row) + ['updated_at' => (string) $row['updated_at']];
    }

    /** Code déjà pris par un autre coupon ? */
    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        return $this->fetchValue(
            'SELECT 1 FROM coupons WHERE code = :code AND coupon_id <> :except',
            ['code' => $code, 'except' => $exceptId ?? 0]
        ) !== null;
    }

    /** Colonnes modifiables par l'admin (liste blanche) : jamais times_used ni updated_at. */
    public const EDITABLE = ['code', 'discount_percent', 'start_date', 'end_date', 'max_uses', 'utm_campaign', 'is_active'];

    /** @param array<string, mixed> $d colonnes de EDITABLE (discount_percent en texte "15.00") */
    public function create(array $d): int
    {
        $this->execute(
            'INSERT INTO coupons (code, discount_percent, start_date, end_date, max_uses, utm_campaign, is_active)
             VALUES (:code, :discount_percent, :start_date, :end_date, :max_uses, :utm_campaign, :is_active)',
            [
                'code' => $d['code'], 'discount_percent' => $d['discount_percent'], 'start_date' => $d['start_date'],
                'end_date' => $d['end_date'], 'max_uses' => $d['max_uses'], 'utm_campaign' => $d['utm_campaign'],
                'is_active' => $d['is_active'] ? 1 : 0,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $d sous-ensemble de EDITABLE */
    public function update(int $couponId, array $d): void
    {
        $set = [];
        $params = ['id' => $couponId];
        foreach (self::EDITABLE as $column) {
            if (array_key_exists($column, $d)) {
                $set[] = "{$column} = :{$column}";
                $params[$column] = $column === 'is_active' ? ($d[$column] ? 1 : 0) : $d[$column];
            }
        }
        if ($set !== []) {
            $this->execute('UPDATE coupons SET ' . implode(', ', $set) . ' WHERE coupon_id = :id', $params);
        }
    }

    /** Activation (UPDATE conditionnel) : true si la ligne a changé. */
    public function setActive(int $couponId, bool $active): bool
    {
        return $this->execute(
            'UPDATE coupons SET is_active = :active WHERE coupon_id = :id AND is_active <> :current',
            ['active' => $active ? 1 : 0, 'id' => $couponId, 'current' => $active ? 1 : 0]
        ) === 1;
    }

    /** Tous les blancs retirés (espaces, tabulations), puis majuscules. */
    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', $code));
    }
}
