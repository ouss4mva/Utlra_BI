<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Géographie : pays (avec leur devise) et villes.
 * Tables : countries, currencies, cities.
 */
final class Geo extends Model
{
    /** @return list<array{id:int, iso_code:string, name:string, region:string, currency_code:string, currency_name:string, currency_symbol:string}> */
    public function countries(): array
    {
        $rows = $this->fetchAll(
            'SELECT c.country_id, c.iso_code, c.name, c.region, c.currency_code,
                    cur.name AS currency_name, cur.symbol AS currency_symbol
               FROM countries c
               JOIN currencies cur ON cur.currency_code = c.currency_code
              ORDER BY c.name'
        );
        return array_map([self::class, 'mapCountry'], $rows);
    }

    /** @return array{id:int, iso_code:string, name:string, region:string, currency_code:string, currency_name:string, currency_symbol:string}|null */
    public function findCountryByIso(string $iso): ?array
    {
        $row = $this->fetchOne(
            'SELECT c.country_id, c.iso_code, c.name, c.region, c.currency_code,
                    cur.name AS currency_name, cur.symbol AS currency_symbol
               FROM countries c
               JOIN currencies cur ON cur.currency_code = c.currency_code
              WHERE c.iso_code = :iso',
            ['iso' => strtoupper($iso)]
        );
        return $row === null ? null : self::mapCountry($row);
    }

    /**
     * Villes d'un pays (code ISO alpha-2). Pays inconnu ou sans ville : liste vide.
     * @return list<array{id:int, name:string, latitude:float, longitude:float}>
     */
    public function citiesByCountryIso(string $iso): array
    {
        $rows = $this->fetchAll(
            'SELECT ci.city_id, ci.name, ci.latitude, ci.longitude
               FROM cities ci
               JOIN countries co ON co.country_id = ci.country_id
              WHERE co.iso_code = :iso
              ORDER BY ci.name',
            ['iso' => strtoupper($iso)]
        );
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['city_id'],
            'name' => (string) $r['name'],
            // DECIMAL renvoyé en texte : coordonnées converties en nombre (ce n'est pas de l'argent)
            'latitude' => (float) $r['latitude'],
            'longitude' => (float) $r['longitude'],
        ], $rows);
    }

    /** La ville existe-t-elle dans ce pays (code ISO alpha-2) ? */
    public function cityBelongsToCountry(int $cityId, string $iso): bool
    {
        return $this->fetchValue(
            'SELECT 1
               FROM cities ci
               JOIN countries co ON co.country_id = ci.country_id
              WHERE ci.city_id = :city_id AND co.iso_code = :iso',
            ['city_id' => $cityId, 'iso' => strtoupper($iso)]
        ) !== null;
    }

    /** Devise du pays (countries.currency_code) ; null si le pays n'existe pas. */
    public function countryCurrency(string $iso): ?string
    {
        $code = $this->fetchValue('SELECT currency_code FROM countries WHERE iso_code = :iso', ['iso' => strtoupper($iso)]);
        return $code === null ? null : (string) $code;
    }

    /**
     * Villes portant ce nom, avec leur pays (script create_admin).
     * @return list<array{id:int, name:string, country_iso:string, country_name:string}>
     */
    public function findCitiesByName(string $name): array
    {
        $rows = $this->fetchAll(
            'SELECT ci.city_id, ci.name, co.iso_code, co.name AS country_name
               FROM cities ci
               JOIN countries co ON co.country_id = ci.country_id
              WHERE ci.name = :name
              ORDER BY ci.city_id',
            ['name' => trim($name)]
        );
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['city_id'],
            'name' => (string) $r['name'],
            'country_iso' => (string) $r['iso_code'],
            'country_name' => (string) $r['country_name'],
        ], $rows);
    }

    private static function mapCountry(array $r): array
    {
        return [
            'id' => (int) $r['country_id'],
            'iso_code' => (string) $r['iso_code'],
            'name' => (string) $r['name'],
            'region' => (string) $r['region'],
            'currency_code' => (string) $r['currency_code'],
            'currency_name' => (string) $r['currency_name'],
            'currency_symbol' => (string) $r['currency_symbol'],
        ];
    }
}
