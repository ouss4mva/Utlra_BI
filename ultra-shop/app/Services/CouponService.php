<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\Money;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Coupon;

/**
 * Codes promo du panier. La session ne garde que le code : il est revalidé à chaque lecture
 * (dates, activation, nombre d'utilisations) et retiré avec un avertissement s'il ne vaut plus rien.
 * Remise = pourcentage du sous-total, arrondi au centime (demi vers le haut).
 */
final class CouponService
{
    public const SESSION_KEY = 'cart_coupon';
    private const ATTEMPTS_KEY = 'coupon_attempts';
    public const MAX_ATTEMPTS = 10;
    public const WINDOW_SECONDS = 600; // 10 minutes

    /** Message unique pour tout refus : ne dit pas si le code existe. */
    public const INVALID_MESSAGE = 'This code is not valid.';

    public function __construct(private readonly Coupon $coupons = new Coupon())
    {
    }

    /**
     * Règles d'un coupon, sans base ni session (fonction pure, testée par tests/run.php).
     * Une date nulle n'est pas vérifiée ; les bornes sont incluses. $date au format AAAA-MM-JJ.
     * @param array<string, mixed>|null $coupon ligne de Coupon::findByCode
     * @return array{valid:bool, reason:?string, discount:int}
     *         reason : unknown | inactive | not_started | expired | exhausted
     */
    public static function evaluate(?array $coupon, int $subtotal, string $date): array
    {
        $reason = match (true) {
            $coupon === null => 'unknown',
            !$coupon['is_active'] => 'inactive',
            $coupon['start_date'] !== null && $date < $coupon['start_date'] => 'not_started',
            $coupon['end_date'] !== null && $date > $coupon['end_date'] => 'expired',
            $coupon['max_uses'] !== null && $coupon['max_uses'] <= $coupon['times_used'] => 'exhausted',
            default => null,
        };
        if ($reason !== null) {
            return ['valid' => false, 'reason' => $reason, 'discount' => 0];
        }
        $discount = min($subtotal, Money::percent(max(0, $subtotal), (string) $coupon['discount_percent']));
        return ['valid' => true, 'reason' => null, 'discount' => $discount];
    }

    /**
     * Vérifie un code pour un sous-total à une date. Aucune écriture.
     * @return array{code:string, percent:string, discount:int}
     * @throws ValidationException 422 (message neutre)
     */
    public function validate(string $code, int $subtotal, string $date): array
    {
        $coupon = $this->coupons->findByCode($code);
        $result = self::evaluate($coupon, $subtotal, $date);
        if (!$result['valid']) {
            throw new ValidationException(['code' => self::INVALID_MESSAGE], 'Invalid code');
        }
        return [
            'code' => (string) $coupon['code'],
            'percent' => (string) $coupon['discount_percent'],
            'discount' => $result['discount'],
        ];
    }

    /**
     * Saisie d'un code : limitée à MAX_ATTEMPTS essais par session sur WINDOW_SECONDS.
     * Code valide -> gardé en session. @throws HttpException 429 | ValidationException 422
     */
    public function apply(mixed $code, int $subtotal, string $date): array
    {
        $this->countAttempt();
        $code = is_string($code) ? $code : '';
        if (Coupon::normalizeCode($code) === '') {
            throw new ValidationException(['code' => 'Please enter a code.']);
        }
        $valid = $this->validate($code, $subtotal, $date);
        Session::set(self::SESSION_KEY, $valid['code']);
        return $valid;
    }

    /** Code saisi gardé en session (sans le revalider), pour le contrôleur de commande. */
    public static function sessionCode(): ?string
    {
        $code = Session::exists() ? Session::get(self::SESSION_KEY) : null;
        return is_string($code) && $code !== '' ? $code : null;
    }

    public function remove(): void
    {
        if (Session::exists()) {
            Session::forget(self::SESSION_KEY);
        }
    }

    /**
     * Code de la session revalidé pour ce sous-total. Retiré de la session s'il n'est plus valable.
     * @return array{coupon:?array{code:string, percent:string, discount:int}, warning:?string}
     */
    public function current(int $subtotal, string $date): array
    {
        $code = Session::exists() ? Session::get(self::SESSION_KEY) : null;
        if (!is_string($code) || $code === '') {
            return ['coupon' => null, 'warning' => null];
        }
        try {
            return ['coupon' => $this->validate($code, $subtotal, $date), 'warning' => null];
        } catch (ValidationException) {
            Session::forget(self::SESSION_KEY);
            return ['coupon' => null, 'warning' => "The code {$code} is no longer valid and was removed."];
        }
    }

    /** Fenêtre glissante : horodatages des essais en session. */
    private function countAttempt(): void
    {
        $now = time();
        $attempts = Session::get(self::ATTEMPTS_KEY, []);
        $attempts = array_values(array_filter(
            is_array($attempts) ? $attempts : [],
            static fn ($t): bool => is_int($t) && $t > $now - self::WINDOW_SECONDS
        ));
        if (count($attempts) >= self::MAX_ATTEMPTS) {
            $retry = max(1, $attempts[0] + self::WINDOW_SECONDS - $now);
            $minutes = (int) ceil($retry / 60);
            throw new HttpException(
                429,
                "Too many codes tried. Please try again in {$minutes} minute" . ($minutes > 1 ? 's' : '') . '.',
                ['Retry-After' => (string) $retry]
            );
        }
        $attempts[] = $now;
        Session::set(self::ATTEMPTS_KEY, $attempts);
    }
}
