<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Models\Collection;
use PDOException;

/**
 * Collections côté administration : création et modification, jamais de suppression ni de désactivation
 * (le schéma n'a pas de colonne is_active). Saison, année et date de lancement sont figées dès qu'un produit
 * y est rattaché : l'analyse des lancements repose sur elles. Saison + année est unique.
 * Accueil : Collection::current() choisit la plus récente lancée qui a des produits actifs.
 */
final class CollectionAdminService
{
    public const SEASONS = ['SS', 'AW'];
    private const LOCKED_FIELDS = ['season', 'season_year', 'launch_date'];

    public function __construct(
        private readonly Collection $collections = new Collection(),
        private readonly ?Database $db = null,
    ) {
    }

    public function list(string $today): array
    {
        $current = $this->collections->current($today);
        return array_map(static fn (array $c): array => self::present($c, $current['id'] ?? null), $this->collections->allWithCounts());
    }

    /** @throws ValidationException 422 */
    public function create(array $input, int $adminId, string $today): array
    {
        $data = self::validate($input, null);
        if ($this->collections->seasonExists($data['season'], $data['season_year'])) {
            throw new ValidationException(['season_year' => "A {$data['season']} {$data['season_year']} collection already exists."]);
        }
        try {
            $id = $this->collections->create($data);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ValidationException(['season_year' => "A {$data['season']} {$data['season_year']} collection already exists."]);
            }
            throw $e;
        }
        AuditLog::record($adminId, 'collection.create', 'collection', $id, [], array_diff_key($data, ['description' => 1]));
        return $this->one($id, $today);
    }

    /**
     * Modification sous verrou de la collection : tant qu'il est tenu, aucun produit ne peut y être rattaché.
     * @throws ValidationException 422 | HttpException 404
     */
    public function update(int $id, array $input, int $adminId, string $today): array
    {
        $diff = ($this->db ?? Database::instance())->transaction(function () use ($id, $input): array {
            $existing = $this->collections->lockById($id) ?? throw HttpException::notFound('Collection not found');
            $data = self::validate($input, $existing);
            if ($this->collections->seasonExists($data['season'], $data['season_year'], $id)) {
                throw new ValidationException(['season_year' => "A {$data['season']} {$data['season_year']} collection already exists."]);
            }
            $changed = array_filter($data, static fn ($v, string $k): bool => $v !== $existing[$k], ARRAY_FILTER_USE_BOTH);
            $this->collections->update($id, $changed);
            $before = [];
            foreach (array_keys($changed) as $key) {
                $before[$key] = $key === 'description' ? '(text)' : $existing[$key];
                $changed[$key] = $key === 'description' ? '(text)' : $changed[$key];
            }
            return ['before' => $before, 'after' => $changed];
        });
        AuditLog::record($adminId, 'collection.update', 'collection', $id, $diff['before'], $diff['after']);
        return $this->one($id, $today);
    }

    /**
     * Règles d'une collection, sans base (tests/run.php). $existing : ligne actuelle avec product_count, ou null.
     * @return array{name:string, season:string, season_year:int, launch_date:string, description:?string}
     * @throws ValidationException 422
     */
    public static function validate(array $in, ?array $existing): array
    {
        $errors = [];
        $str = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : (is_int($in[$k] ?? null) ? (string) $in[$k] : '');

        $name = $str('name');
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = 'Name: 1 to 80 characters.';
        }
        $description = $str('description');
        if (mb_strlen($description) > 5000) {
            $errors['description'] = 'Must be at most 5000 characters.';
        }

        $season = strtoupper($str('season'));
        $year = filter_var($str('season_year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
        $launch = $str('launch_date');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $launch);
        $values = ['season' => $season, 'season_year' => $year === false ? null : $year, 'launch_date' => $launch];

        $locked = $existing !== null && $existing['product_count'] > 0;
        if ($locked) {
            // Champs figés : une valeur différente est refusée, une valeur absente garde l'actuelle
            foreach (self::LOCKED_FIELDS as $key) {
                $given = $str($key) === '' ? null : $values[$key];
                if ($given !== null && $given !== $existing[$key]) {
                    $errors[$key] = "Locked: {$existing['product_count']} product(s) belong to this collection.";
                }
                $values[$key] = $existing[$key];
            }
        } else {
            if (!in_array($season, self::SEASONS, true)) {
                $errors['season'] = 'Choose SS (spring-summer) or AW (autumn-winter).';
            }
            if ($year === false) {
                $errors['season_year'] = 'Year: from 2000 to 2100.';
            }
            if ($d === false || $d->format('Y-m-d') !== $launch) {
                $errors['launch_date'] = 'Must be a date (YYYY-MM-DD).';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [
            'name' => $name,
            'season' => (string) $values['season'],
            'season_year' => (int) $values['season_year'],
            'launch_date' => (string) $values['launch_date'],
            'description' => $description === '' ? null : $description,
        ];
    }

    /** @param array<string, mixed> $c ligne de Collection (+ product_count) */
    public static function present(array $c, ?int $currentId): array
    {
        $locked = $c['product_count'] > 0 ? "Locked: {$c['product_count']} product(s) belong to this collection." : null;
        return $c + [
            'is_current' => $c['id'] === $currentId,
            'locked' => ['season' => $locked, 'season_year' => $locked, 'launch_date' => $locked],
        ];
    }

    private function one(int $id, string $today): array
    {
        foreach ($this->list($today) as $c) {
            if ($c['id'] === $id) {
                return $c;
            }
        }
        throw HttpException::notFound('Collection not found');
    }
}
