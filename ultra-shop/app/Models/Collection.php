<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Collections saisonnières (SS25, AW25...). Table : collections.
 */
final class Collection extends Model
{
    private const COLUMNS = 'c.collection_id, c.name, c.season, c.season_year, c.launch_date, c.description';

    /** @return list<array<string, mixed>> la plus récente d'abord */
    public function all(): array
    {
        $rows = $this->fetchAll('SELECT ' . self::COLUMNS . ' FROM collections c ORDER BY c.launch_date DESC');
        return array_map([self::class, 'map'], $rows);
    }

    /**
     * Collection courante (accueil) : la plus récente déjà lancée (launch_date <= $today) qui a au moins un produit actif ;
     * à défaut, la plus récente lancée. Une collection créée par l'admin, encore vide, ne remplace donc pas l'actuelle.
     */
    public function current(string $today): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM collections c
              WHERE c.launch_date <= :today
              ORDER BY EXISTS (SELECT 1 FROM products p WHERE p.collection_id = c.collection_id AND p.is_active = 1) DESC,
                       c.launch_date DESC
              LIMIT 1',
            ['today' => $today]
        );
        return $row === null ? null : self::map($row);
    }

    /**
     * Toutes les collections avec leur nombre de produits (admin), la plus récente d'abord.
     * @return list<array<string, mixed>> map() + product_count
     */
    public function allWithCounts(): array
    {
        $rows = $this->fetchAll(
            'SELECT ' . self::COLUMNS . ',
                    (SELECT COUNT(*) FROM products p WHERE p.collection_id = c.collection_id) AS product_count
               FROM collections c ORDER BY c.launch_date DESC, c.collection_id DESC'
        );
        return array_map(static fn (array $r): array => self::map($r) + ['product_count' => (int) $r['product_count']], $rows);
    }

    public function findById(int $id): ?array
    {
        $row = $this->fetchOne('SELECT ' . self::COLUMNS . ' FROM collections c WHERE c.collection_id = :id', ['id' => $id]);
        return $row === null ? null : self::map($row);
    }

    /**
     * Verrou sur la collection (SELECT ... FOR UPDATE) et nombre de produits rattachés. Tant que le verrou est tenu,
     * aucun produit ne peut y être rattaché (la clé étrangère attend le verrou de la ligne parente).
     * @return array<string, mixed>|null map() + product_count
     */
    public function lockById(int $id): ?array
    {
        $row = $this->fetchOne('SELECT ' . self::COLUMNS . ' FROM collections c WHERE c.collection_id = :id FOR UPDATE', ['id' => $id]);
        if ($row === null) {
            return null;
        }
        $count = (int) $this->fetchValue('SELECT COUNT(*) FROM products WHERE collection_id = :id', ['id' => $id]);
        return self::map($row) + ['product_count' => $count];
    }

    /** Saison + année déjà prise par une autre collection ? */
    public function seasonExists(string $season, int $year, ?int $exceptId = null): bool
    {
        return $this->fetchValue(
            'SELECT 1 FROM collections WHERE season = :season AND season_year = :year AND collection_id <> :except',
            ['season' => $season, 'year' => $year, 'except' => $exceptId ?? 0]
        ) !== null;
    }

    /** @param array{name:string, season:string, season_year:int, launch_date:string, description:?string} $d */
    public function create(array $d): int
    {
        $this->execute(
            'INSERT INTO collections (name, season, season_year, launch_date, description)
             VALUES (:name, :season, :season_year, :launch_date, :description)',
            ['name' => $d['name'], 'season' => $d['season'], 'season_year' => $d['season_year'],
             'launch_date' => $d['launch_date'], 'description' => $d['description']]
        );
        return $this->db->lastInsertId();
    }

    /** Colonnes modifiables (liste blanche) : name, description ; season, season_year, launch_date (service : sans produit). */
    public const EDITABLE = ['name', 'description', 'season', 'season_year', 'launch_date'];

    /** @param array<string, mixed> $d */
    public function update(int $id, array $d): void
    {
        $set = [];
        $params = ['id' => $id];
        foreach (self::EDITABLE as $column) {
            if (array_key_exists($column, $d)) {
                $set[] = "{$column} = :{$column}";
                $params[$column] = $d[$column];
            }
        }
        if ($set !== []) {
            $this->execute('UPDATE collections SET ' . implode(', ', $set) . ' WHERE collection_id = :id', $params);
        }
    }

    /** "AW26" -> collection, pour le script de démonstration. */
    public function findByCode(string $code): ?array
    {
        if (!preg_match('/^(SS|AW)(\d{2})$/', strtoupper($code), $m)) {
            return null;
        }
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM collections c WHERE c.season = :season AND c.season_year = :year',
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
