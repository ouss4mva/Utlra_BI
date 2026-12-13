<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Collections saisonnières (SS25, AW25...). Table : collections.
 */
final class Collection extends Model
{
    private const COLUMNS = 'collection_id, name, season, season_year, launch_date, description';

    /** @return list<array<string, mixed>> la plus récente d'abord */
    public function all(): array
    {
        $rows = $this->fetchAll('SELECT ' . self::COLUMNS . ' FROM collections ORDER BY launch_date DESC');
        return array_map([self::class, 'map'], $rows);
    }

    /** Collection courante : la plus récente déjà lancée (launch_date <= $today). */
    public function current(string $today): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM collections WHERE launch_date <= :today ORDER BY launch_date DESC LIMIT 1',
            ['today' => $today]
        );
        return $row === null ? null : self::map($row);
    }

    /** "AW26" -> collection, pour le script de démonstration. */
    public function findByCode(string $code): ?array
    {
        if (!preg_match('/^(SS|AW)(\d{2})$/', strtoupper($code), $m)) {
            return null;
        }
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM collections WHERE season = :season AND season_year = :year',
            ['season' => $m[1], 'year' => 2000 + (int) $m[2]]
        );
        return $row === null ? null : self::map($row);
    }

    /** @return array{id:int, code:string, name:string, season:string, season_year:int, launch_date:string, description:?string} */
    private static function map(array $r): array
    {
        return [
            'id' => (int) $r['collection_id'],
            'code' => $r['season'] . substr((string) $r['season_year'], -2),
            'name' => (string) $r['name'],
            'season' => (string) $r['season'],
            'season_year' => (int) $r['season_year'],
            'launch_date' => (string) $r['launch_date'],
            'description' => $r['description'] === null ? null : (string) $r['description'],
        ];
    }
}
