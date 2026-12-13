<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Base des modèles : app/Models est le SEUL endroit où l'on écrit du SQL.
 * Toujours des requêtes préparées avec paramètres, jamais de concaténation de valeurs.
 */
abstract class Model
{
    protected readonly Database $db;

    /** La connexion partagée par défaut ; une autre peut être injectée (tests, scripts). */
    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::instance();
    }

    /** @return list<array<string, mixed>> */
    protected function fetchAll(string $sql, array $params = []): array
    {
        return $this->db->run($sql, $params)->fetchAll();
    }

    /** @return array<string, mixed>|null */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->db->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    protected function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->db->run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** INSERT / UPDATE / DELETE : renvoie le nombre de lignes touchées. */
    protected function execute(string $sql, array $params = []): int
    {
        return $this->db->run($sql, $params)->rowCount();
    }

    /**
     * Liste IN (...) de paramètres nommés : jamais de valeur concaténée dans le SQL.
     * @param list<int> $ids
     * @return array{0:?string, 1:array<string, int>} [":p0, :p1", ["p0" => 3, "p1" => 7]] ; null si liste vide
     */
    protected static function inList(array $ids, string $prefix): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [null, []];
        }
        $params = [];
        foreach ($ids as $i => $id) {
            $params[$prefix . $i] = $id;
        }
        return [implode(', ', array_map(static fn (string $k): string => ':' . $k, array_keys($params))), $params];
    }

    /**
     * Motif LIKE "contient" avec les jokers échappés (caractère d'échappement "!") :
     * "50%_off" cherche le texte exact, pas "tout". À utiliser avec  LIKE :x ESCAPE '!'
     */
    protected static function likeContains(string $text): string
    {
        return '%' . strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    /** Idem pour "commence par" :  LIKE :x ESCAPE '!' */
    protected static function likeStartsWith(string $text): string
    {
        return strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
