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
}
