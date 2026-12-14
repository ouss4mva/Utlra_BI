<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use InvalidArgumentException;
use RuntimeException;

/**
 * Frais de port par pays, dans la devise du pays (config/config.php, clé "shipping").
 * Livraison offerte quand le sous-total après remise atteint le seuil de la devise.
 */
final class ShippingService
{
    /** @var array{rates: array<string, array{fee:int, currency:string}>, free_from: array<string, int>} */
    private readonly array $config;

    /** @param array<string, mixed>|null $config null = config/config.php (les tests passent la leur) */
    public function __construct(?array $config = null)
    {
        $config ??= Config::get('shipping');
        if (!is_array($config) || !is_array($config['rates'] ?? null) || !is_array($config['free_from'] ?? null)) {
            throw new RuntimeException("Missing 'shipping' settings in config/config.php (see config.example.php).");
        }
        $this->config = $config;
    }

    /**
     * Seuils de livraison offerte, par devise, en centimes (affichés dans l'en-tête et le pied de page).
     * @return array<string, int> devise => centimes
     */
    public function freeFrom(): array
    {
        $out = [];
        foreach ($this->config['free_from'] as $currency => $cents) {
            if (is_string($currency) && is_int($cents) && $cents > 0) {
                $out[strtoupper($currency)] = $cents;
            }
        }
        return $out;
    }

    public function ships(string $iso): bool
    {
        return isset($this->config['rates'][strtoupper($iso)]);
    }

    /**
     * Devis de livraison.
     * @param int $subtotalAfterDiscount centimes, dans la devise du pays
     * @return array{country:string, currency:string, fee:int, free:bool, free_from:int, remaining:int}
     *         remaining : montant à ajouter pour la livraison offerte (0 si déjà offerte)
     * @throws InvalidArgumentException pays non livré
     */
    public function quote(string $iso, int $subtotalAfterDiscount): array
    {
        $iso = strtoupper($iso);
        $rate = $this->config['rates'][$iso] ?? null;
        if (!is_array($rate)) {
            throw new InvalidArgumentException("No shipping rate for country '{$iso}'.");
        }
        $currency = (string) $rate['currency'];
        $freeFrom = $this->config['free_from'][$currency] ?? null;
        if (!is_int($freeFrom) || !is_int($rate['fee'])) {
            throw new RuntimeException("Invalid shipping settings for '{$iso}'.");
        }

        $free = $subtotalAfterDiscount >= $freeFrom;
        return [
            'country' => $iso,
            'currency' => $currency,
            'fee' => $free ? 0 : $rate['fee'],
            'free' => $free,
            'free_from' => $freeFrom,
            'remaining' => $free ? 0 : $freeFrom - $subtotalAfterDiscount,
        ];
    }
}
