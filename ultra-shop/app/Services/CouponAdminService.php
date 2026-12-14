<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Money;
use App\Core\ValidationException;
use App\Models\Coupon;
use PDOException;

/**
 * Codes promo côté administration. Jamais supprimés (désactivés) ; times_used n'est jamais modifiable.
 * Dès qu'un code a servi (times_used > 0), code et utm_campaign sont figés : l'analyse des campagnes
 * relie les commandes à ces valeurs. utm_campaign est obligatoire à la création et dès qu'on le change ;
 * un ancien code sans campagne (WELCOME10) reste modifiable sur ses autres champs.
 */
final class CouponAdminService
{
    public const CODE_PATTERN = '/^[A-Z0-9_-]{4,30}$/';
    public const UTM_PATTERN = '/^[a-z0-9_]{3,40}$/';

    public function __construct(
        private readonly Coupon $coupons = new Coupon(),
        private readonly ?Database $db = null,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(array $query, string $today): array
    {
        $active = $query['active'] ?? null;
        $active = $active === '1' ? true : ($active === '0' ? false : null);
        return array_map(static fn (array $c): array => self::present($c, $today), $this->coupons->listAll($active));
    }

    /** @throws ValidationException 422 */
    public function create(array $input, int $adminId, string $today): array
    {
        $data = self::validate($input, null);
        $data['is_active'] = array_key_exists('is_active', $input) ? AdminCatalogService::bool($input['is_active'], 'is_active') : true;
        if ($this->coupons->codeExists($data['code'])) {
            throw new ValidationException(['code' => 'This code already exists.']);
        }
        try {
            $id = $this->coupons->create($data);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ValidationException(['code' => 'This code already exists.']);
            }
            throw $e;
        }
        AuditLog::record($adminId, 'coupon.create', 'coupon', $id, [], $data);
        return self::present((array) $this->coupons->findById($id) + ['orders' => 0], $today);
    }

    /**
     * Modification sous verrou : times_used relu sous le verrou, une commande simultanée ne peut pas
     * faire passer le code de "libre" à "utilisé" pendant qu'on le renomme.
     * @throws ValidationException 422 | HttpException 404
     */
    public function update(int $couponId, array $input, int $adminId, string $today): array
    {
        $diff = ($this->db ?? Database::instance())->transaction(function () use ($couponId, $input): array {
            $existing = $this->coupons->lockById($couponId) ?? throw HttpException::notFound('Coupon not found');
            $data = self::validate($input, $existing);
            if ($data['code'] !== $existing['code'] && $this->coupons->codeExists($data['code'], $couponId)) {
                throw new ValidationException(['code' => 'This code already exists.']);
            }
            $changed = array_filter($data, static fn ($v, string $k): bool => $v !== self::comparable($existing, $k), ARRAY_FILTER_USE_BOTH);
            $this->coupons->update($couponId, $changed);
            $before = [];
            foreach (array_keys($changed) as $key) {
                $before[$key] = self::comparable($existing, $key);
            }
            return ['before' => $before, 'after' => $changed];
        });
        AuditLog::record($adminId, 'coupon.update', 'coupon', $couponId, $diff['before'], $diff['after']);
        return $this->one($couponId, $today);
    }

    /** @throws ValidationException 409 déjà dans cet état | HttpException 404 */
    public function setActive(int $couponId, mixed $active, int $adminId, string $today): array
    {
        $active = AdminCatalogService::bool($active, 'is_active');
        ($this->db ?? Database::instance())->transaction(function () use ($couponId, $active): void {
            $coupon = $this->coupons->lockById($couponId) ?? throw HttpException::notFound('Coupon not found');
            if ($coupon['is_active'] === $active || !$this->coupons->setActive($couponId, $active)) {
                $message = $active ? 'This code is already active.' : 'This code is already inactive.';
                throw new ValidationException(['is_active' => $message], $message, 409);
            }
        });
        AuditLog::record($adminId, $active ? 'coupon.activate' : 'coupon.deactivate', 'coupon', $couponId, ['is_active' => !$active], ['is_active' => $active]);
        return $this->one($couponId, $today);
    }

    /**
     * Règles d'un coupon, sans base (tests/run.php). $existing : ligne actuelle (modification) ou null (création).
     * @return array{code:string, discount_percent:string, start_date:?string, end_date:?string, max_uses:?int, utm_campaign:?string}
     * @throws ValidationException 422
     */
    public static function validate(array $in, ?array $existing): array
    {
        $errors = [];
        $used = $existing !== null && $existing['times_used'] > 0;
        $lockedMessage = $used ? "Locked: this code has already been used {$existing['times_used']} time(s)." : '';
        $str = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : (is_int($in[$k] ?? null) ? (string) $in[$k] : '');

        // Code : majuscules, 4 à 30 caractères A-Z 0-9 _ -
        $code = strtoupper($str('code'));
        if ($used && $code !== '' && $code !== $existing['code']) {
            $errors['code'] = $lockedMessage;
        } elseif ($used || ($existing !== null && $code === '')) {
            $code = $existing['code'];
        } elseif (!preg_match(self::CODE_PATTERN, $code)) {
            $errors['code'] = 'Code: 4 to 30 characters, A-Z, 0-9, _ or -.';
        }

        // Remise : 1 à 100, 2 décimales au plus
        $percent = $str('discount_percent');
        $cents = preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $percent) ? Money::toCents($percent) : null;
        if ($cents === null || $cents < 100 || $cents > 10000) {
            $errors['discount_percent'] = 'Discount: a percentage from 1 to 100 (at most 2 decimals).';
        }

        // Dates facultatives (vide = sans limite), début <= fin
        $dates = [];
        foreach (['start_date', 'end_date'] as $key) {
            $value = $str($key);
            $d = $value === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($value !== '' && ($d === false || $d->format('Y-m-d') !== $value)) {
                $errors[$key] = 'Must be a date (YYYY-MM-DD).';
            }
            $dates[$key] = $value === '' ? null : $value;
        }
        if (!isset($errors['start_date'], $errors['end_date']) && $dates['start_date'] !== null && $dates['end_date'] !== null
            && $dates['start_date'] > $dates['end_date']) {
            $errors['end_date'] = 'The end date must be on or after the start date.';
        }

        // Nombre maximal d'utilisations : facultatif, au moins 1 et jamais sous times_used
        $maxRaw = $str('max_uses');
        $maxUses = null;
        if ($maxRaw !== '') {
            $maxUses = filter_var($maxRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000000]]);
            if ($maxUses === false) {
                $errors['max_uses'] = 'Max uses: a whole number of at least 1, or empty for no limit.';
                $maxUses = null;
            } elseif ($existing !== null && $maxUses < $existing['times_used']) {
                $errors['max_uses'] = "Max uses cannot be below the {$existing['times_used']} use(s) already made.";
            }
        }

        // Campagne UTM : obligatoire à la création et dès qu'on la change ; figée après la première utilisation
        $utm = $str('utm_campaign');
        $current = $existing['utm_campaign'] ?? null;
        if ($existing !== null && $utm === ($current ?? '')) {
            $utm = $current; // inchangée (un ancien code sans campagne reste sans campagne)
        } elseif ($used) {
            $errors['utm_campaign'] = $lockedMessage;
        } elseif ($utm === '') {
            $errors['utm_campaign'] = 'The UTM campaign is required (e.g. aw26_launch).';
        } elseif (!preg_match(self::UTM_PATTERN, $utm)) {
            $errors['utm_campaign'] = 'UTM campaign: 3 to 40 characters, a-z, 0-9 or _.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [
            'code' => $code,
            'discount_percent' => Money::fromCents((int) $cents),
            'start_date' => $dates['start_date'],
            'end_date' => $dates['end_date'],
            'max_uses' => $maxUses === null ? null : (int) $maxUses,
            'utm_campaign' => $utm === '' ? null : $utm,
        ];
    }

    /** @param array<string, mixed> $c ligne de Coupon (+ orders) */
    public static function present(array $c, string $today): array
    {
        $evaluation = CouponService::evaluate($c, 0, $today);
        $state = $evaluation['valid'] ? 'valid' : $evaluation['reason'];
        $locked = $c['times_used'] > 0 ? "Locked: used {$c['times_used']} time(s)." : null;
        return [
            'id' => $c['id'],
            'code' => $c['code'],
            'discount_percent' => $c['discount_percent'],
            'start_date' => $c['start_date'],
            'end_date' => $c['end_date'],
            'max_uses' => $c['max_uses'],
            'times_used' => $c['times_used'],
            'orders' => $c['orders'] ?? null,
            'utm_campaign' => $c['utm_campaign'],
            'is_active' => $c['is_active'],
            'state' => $state, // valid | inactive | not_started | expired | exhausted
            'locked' => ['code' => $locked, 'utm_campaign' => $locked],
            'updated_at' => isset($c['updated_at']) ? Clock::iso($c['updated_at']) : null,
        ];
    }

    private function one(int $couponId, string $today): array
    {
        foreach ($this->coupons->listAll() as $c) {
            if ($c['id'] === $couponId) {
                return self::present($c, $today);
            }
        }
        throw HttpException::notFound('Coupon not found');
    }

    /** Valeur actuelle comparable à la valeur validée. */
    private static function comparable(array $existing, string $key): mixed
    {
        $v = $existing[$key] ?? null;
        return $key === 'discount_percent' ? Money::fromCents(Money::toCents((string) $v)) : $v;
    }
}
