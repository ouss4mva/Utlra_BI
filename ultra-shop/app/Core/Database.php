<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Connexion PDO unique, ouverte à la première utilisation.
 * Ne contient aucune requête : le SQL est écrit uniquement dans app/Models.
 */
final class Database
{
    private static ?self $instance = null;
    private ?PDO $pdo = null;
    private int $queryCount = 0;

    /** @param array<string, mixed> $config clés host, port, name, user, password, charset */
    public function __construct(private readonly array $config)
    {
    }

    public static function instance(): self
    {
        return self::$instance ??= new self((array) Config::get('db', []));
    }

    /** Remplace l'instance partagée (tests, scripts sur une autre base). */
    public static function setInstance(?self $db): void
    {
        self::$instance = $db;
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= $this->connect();
    }

    private function connect(): PDO
    {
        $c = $this->config;
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $c['host'] ?? '127.0.0.1',
            (int) ($c['port'] ?? 3306),
            $c['name'] ?? 'ultra_oltp',
            $c['charset'] ?? 'utf8mb4'
        );

        try {
            return new PDO($dsn, (string) ($c['user'] ?? 'root'), (string) ($c['password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::ATTR_TIMEOUT => 5,
                // Session MySQL en UTC, comme PHP (App::bootstrap) : NOW() et CURRENT_TIMESTAMP en UTC
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
            ]);
        } catch (PDOException $e) {
            // Nouvelle exception sans "previous" : la trace d'origine contiendrait le mot de passe
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), (int) $e->getCode());
        }
    }

    /**
     * Prépare et exécute une requête avec paramètres typés.
     * @param array<int|string, mixed> $params
     */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        foreach ($params as $key => $value) {
            $name = is_int($key) ? $key + 1 : (str_starts_with($key, ':') ? $key : ':' . $key);
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue($name, $value, $type);
        }
        $stmt->execute();
        $this->queryCount++;
        return $stmt;
    }

    /** Nombre de requêtes exécutées depuis le début de la requête HTTP (en-tête X-Debug-Queries en mode debug). */
    public function queryCount(): int
    {
        return $this->queryCount;
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Exécute $work dans une transaction : COMMIT si tout passe, ROLLBACK sinon (l'exception est relancée).
     * Si une transaction est déjà ouverte, $work s'exécute dans celle-ci (pas de transactions imbriquées).
     *
     * @template T
     * @param callable(Database):T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            return $work($this);
        }

        $pdo->beginTransaction();
        try {
            $result = $work($this);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
