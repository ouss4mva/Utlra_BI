<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Devises vendues. Table : currencies.
 * La colonne symbol contient le code : l'affichage passe par Money::format().
 */
final class Currency extends Model
{
    /** @return list<array{code:string, name:string, rate_to_eur:string}> taux en texte (DECIMAL) */
    public function all(): array
    {
        $rows = $this->fetchAll('SELECT currency_code, name, rate_to_eur FROM currencies ORDER BY currency_code');
        return array_map(static fn (array $r): array => [
            'code' => (string) $r['currency_code'],
            'name' => (string) $r['name'],
            'rate_to_eur' => (string) $r['rate_to_eur'],
        ], $rows);
    }

    /** Taux courant vers l'EUR, en texte décimal ("1.170000") ; null si la devise n'existe pas. */
    public function rate(string $code): ?string
    {
        $rate = $this->fetchValue('SELECT rate_to_eur FROM currencies WHERE currency_code = :code', ['code' => strtoupper($code)]);
        return $rate === null ? null : (string) $rate;
    }
}
