<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Répartition d'une remise sur les lignes, au prorata de leur montant, sans flottant.
 * Méthode du plus fort reste : chaque ligne reçoit la partie entière de remise × ligne / total,
 * puis les centimes restants vont aux lignes dont la partie fractionnaire est la plus grande.
 * Garanties : somme = remise exacte ; aucune ligne ne reçoit plus que son propre montant.
 */
final class DiscountAllocator
{
    /**
     * @param array<array-key, int> $lineTotals montants des lignes en centimes (>= 0)
     * @return array<array-key, int> remise de chaque ligne, mêmes clés, même ordre
     * @throws InvalidArgumentException remise négative ou supérieure au total
     */
    public static function allocate(array $lineTotals, int $discount): array
    {
        $total = 0;
        foreach ($lineTotals as $amount) {
            if (!is_int($amount) || $amount < 0) {
                throw new InvalidArgumentException('Line totals must be non-negative integers (cents).');
            }
            $total += $amount;
        }
        if ($discount < 0 || $discount > $total) {
            throw new InvalidArgumentException('Discount must be between 0 and the total.');
        }

        $shares = array_map(static fn (): int => 0, $lineTotals);
        if ($discount === 0) {
            return $shares;
        }

        $remainders = [];
        $given = 0;
        foreach ($lineTotals as $key => $amount) {
            $product = $discount * $amount; // entier : pas de flottant
            $shares[$key] = intdiv($product, $total);
            $remainders[$key] = $product % $total;
            $given += $shares[$key];
        }

        // Centimes restants (moins que le nombre de lignes) : plus grands restes d'abord,
        // à égalité la ligne la plus chère, puis l'ordre d'origine
        $order = array_keys($lineTotals);
        $position = array_flip($order);
        usort($order, static fn ($a, $b): int => [$remainders[$b], $lineTotals[$b], $position[$a]]
            <=> [$remainders[$a], $lineTotals[$a], $position[$b]]);

        for ($left = $discount - $given, $i = 0; $left > 0; $left--, $i++) {
            $shares[$order[$i]]++;
        }
        return $shares;
    }
}
