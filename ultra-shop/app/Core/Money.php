<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use OverflowException;

/**
 * Argent en centimes entiers : jamais de flottant.
 * PDO renvoie les DECIMAL sous forme de texte ("49.90") : toCents() les convertit sans passer par float.
 */
final class Money
{
    /** Symboles des devises vendues ; repli sur le code ISO. */
    private const SYMBOLS = ['EUR' => '€', 'GBP' => '£', 'USD' => '$'];

    /** "49.90" | "49.9" | "49" | 49 -> 4990. Refuse plus de 2 décimales et les flottants. */
    public static function toCents(string|int $amount): int
    {
        if (is_int($amount)) {
            return self::mul($amount, 100);
        }
        $amount = trim($amount);
        if (!preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $amount, $m)) {
            throw new InvalidArgumentException("Invalid money amount: '{$amount}'");
        }
        $units = self::mul((int) $m[2], 100);
        $cents = (int) str_pad($m[3] ?? '', 2, '0');
        $total = $units + $cents;
        return $m[1] === '-' ? -$total : $total;
    }

    /**
     * Saisie d'un montant par l'admin : texte décimal à point ("49.90", "49.9", "49"), 2 décimales maximum,
     * strictement positif, au plus 8 chiffres avant le point (DECIMAL(10,2)). null si refusé
     * ("49,90", "1.999", "-5", "0", "", flottant ou autre type).
     */
    public static function parsePositive(mixed $input): ?int
    {
        if (is_int($input)) {
            $input = (string) $input;
        }
        if (!is_string($input) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', trim($input))) {
            return null;
        }
        $cents = self::toCents(trim($input));
        return $cents > 0 ? $cents : null;
    }

    /** 4990 -> "49.90" (format attendu par une colonne DECIMAL). */
    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        return $sign . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 499000, 'EUR' -> "€4,990.00" */
    public static function format(int $cents, string $currency): string
    {
        $currency = strtoupper($currency);
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $units = number_format(intdiv($abs, 100), 0, '.', ',');
        $decimals = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
        $symbol = self::SYMBOLS[$currency] ?? $currency . ' ';
        return $sign . $symbol . $units . '.' . $decimals;
    }

    public static function symbol(string $currency): string
    {
        return self::SYMBOLS[strtoupper($currency)] ?? strtoupper($currency);
    }

    /**
     * Multiplie un montant par un décimal donné en texte (taux de change "0.856000",
     * pourcentage "15.00" / 100...), arrondi au centime le plus proche (demi vers le haut).
     */
    public static function multiply(int $cents, string $factor): int
    {
        if (!preg_match('/^(-)?(\d+)(?:\.(\d{1,8}))?$/', trim($factor), $m)) {
            throw new InvalidArgumentException("Invalid decimal factor: '{$factor}'");
        }
        $scale = strlen($m[3] ?? '');
        $pow = 10 ** $scale;
        $scaled = self::mul((int) $m[2], $pow) + (int) ($m[3] ?? 0);
        if ($m[1] === '-') {
            $scaled = -$scaled;
        }

        $product = self::mul($cents, $scaled);
        $quotient = intdiv($product, $pow);
        $remainder = abs($product % $pow);
        if ($remainder * 2 >= $pow) { // arrondi demi vers le haut (en valeur absolue)
            $quotient += $product < 0 ? -1 : 1;
        }
        return $quotient;
    }

    /** Pourcentage d'un montant : percent(10000, "15.00") -> 1500 */
    public static function percent(int $cents, string $percent): int
    {
        return self::multiply($cents, self::divideBy100($percent));
    }

    /** "15.5" -> "0.155" sans flottant */
    private static function divideBy100(string $decimal): string
    {
        if (!preg_match('/^(\d+)(?:\.(\d+))?$/', trim($decimal), $m)) {
            throw new InvalidArgumentException("Invalid percent: '{$decimal}'");
        }
        $digits = ltrim($m[1], '0') . ($m[2] ?? '');
        $scale = strlen($m[2] ?? '') + 2;
        $digits = str_pad($digits === '' ? '0' : $digits, $scale + 1, '0', STR_PAD_LEFT);
        return substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
    }

    /** Multiplication entière avec contrôle de dépassement. */
    private static function mul(int $a, int $b): int
    {
        $r = $a * $b;
        if (!is_int($r)) {
            throw new OverflowException('Money amount overflow');
        }
        return $r;
    }
}
