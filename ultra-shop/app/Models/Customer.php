<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Clients et administrateurs (table customers).
 * findById / findByEmail renvoient la ligne brute, hash compris : usage interne (connexion) uniquement.
 * Tout ce qui sort vers une vue ou l'API passe par publicProfile().
 */
final class Customer extends Model
{
    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM customers WHERE customer_id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM customers WHERE email = :email',
            ['email' => self::normalizeEmail($email)]
        );
    }

    public function existsByEmail(string $email): bool
    {
        return $this->fetchValue(
            'SELECT 1 FROM customers WHERE email = :email',
            ['email' => self::normalizeEmail($email)]
        ) !== null;
    }

    /**
     * Client avec sa ville, son pays et la devise du pays. Sans password_hash.
     * @return array<string, mixed>|null
     */
    public function findWithGeo(int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT cu.customer_id, cu.first_name, cu.last_name, cu.email, cu.role, cu.phone, cu.gender,
                    cu.birth_date, cu.loyalty_tier, cu.marketing_opt_in, cu.created_at,
                    cu.city_id, ci.name AS city_name,
                    co.iso_code AS country_iso, co.name AS country_name, co.currency_code
               FROM customers cu
               JOIN cities ci ON ci.city_id = cu.city_id
               JOIN countries co ON co.country_id = ci.country_id
              WHERE cu.customer_id = :id',
            ['id' => $id]
        );
        return $row === null ? null : self::publicProfile($row);
    }

    /**
     * Insère un client et renvoie son identifiant.
     * @param array{city_id:int, first_name:string, last_name:string, email:string, password_hash:string,
     *              role?:string, gender?:?string, birth_date?:?string, marketing_opt_in?:bool,
     *              first_utm_source?:?string, first_utm_campaign?:?string} $data
     */
    public function create(array $data): int
    {
        $this->execute(
            'INSERT INTO customers
                (city_id, first_name, last_name, email, password_hash, role, gender, birth_date,
                 marketing_opt_in, first_utm_source, first_utm_campaign)
             VALUES
                (:city_id, :first_name, :last_name, :email, :password_hash, :role, :gender, :birth_date,
                 :marketing_opt_in, :first_utm_source, :first_utm_campaign)',
            [
                'city_id' => $data['city_id'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => self::normalizeEmail($data['email']),
                'password_hash' => $data['password_hash'],
                'role' => $data['role'] ?? 'customer',
                'gender' => $data['gender'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'marketing_opt_in' => !empty($data['marketing_opt_in']) ? 1 : 0,
                'first_utm_source' => $data['first_utm_source'] ?? null,
                'first_utm_campaign' => $data['first_utm_campaign'] ?? null,
            ]
        );
        return $this->db->lastInsertId();
    }

    /** Suppression (scripts de test seulement : clients temporaires sans commande). */
    public function deleteById(int $id): int
    {
        return $this->execute('DELETE FROM customers WHERE customer_id = :id', ['id' => $id]);
    }

    /**
     * Seules colonnes modifiables par le client (liste blanche, appliquée ici ET dans AccountService) :
     * jamais role, password_hash, email, loyalty_tier, first_utm_*, created_at.
     */
    public const PROFILE_COLUMNS = ['first_name', 'last_name', 'phone', 'gender', 'birth_date', 'marketing_opt_in', 'city_id'];

    /**
     * Met à jour le profil. Toute clé hors PROFILE_COLUMNS est ignorée ; les noms de colonnes viennent
     * de la constante, jamais de l'entrée. updated_at est mis à jour par la base si une valeur change.
     * @param array<string, mixed> $fields
     * @return int lignes modifiées (0 si rien n'a changé)
     */
    public function updateProfile(int $id, array $fields): int
    {
        $set = [];
        $params = ['id' => $id];
        foreach (self::PROFILE_COLUMNS as $column) {
            if (array_key_exists($column, $fields)) {
                $set[] = "{$column} = :{$column}";
                $params[$column] = $column === 'marketing_opt_in' ? ($fields[$column] ? 1 : 0) : $fields[$column];
            }
        }
        if ($set === []) {
            return 0;
        }
        return $this->execute('UPDATE customers SET ' . implode(', ', $set) . ' WHERE customer_id = :id', $params);
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->execute(
            'UPDATE customers SET password_hash = :hash WHERE customer_id = :id',
            ['hash' => $hash, 'id' => $id]
        );
    }

    /**
     * Profil exposable : password_hash est toujours retiré, types convertis.
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function publicProfile(array $row): array
    {
        unset($row['password_hash']);

        $profile = [
            'id' => (int) ($row['customer_id'] ?? 0),
            'first_name' => (string) ($row['first_name'] ?? ''),
            'last_name' => (string) ($row['last_name'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'role' => (string) ($row['role'] ?? 'customer'),
            'phone' => $row['phone'] ?? null,
            'gender' => $row['gender'] ?? null,
            'birth_date' => $row['birth_date'] ?? null,
            'loyalty_tier' => (string) ($row['loyalty_tier'] ?? 'standard'),
            'marketing_opt_in' => (bool) ($row['marketing_opt_in'] ?? false),
            'city_id' => isset($row['city_id']) ? (int) $row['city_id'] : null,
            'created_at' => $row['created_at'] ?? null,
        ];
        // Colonnes géographiques présentes seulement avec findWithGeo()
        foreach (['city_name', 'country_iso', 'country_name', 'currency_code'] as $key) {
            if (array_key_exists($key, $row)) {
                $profile[$key] = $row[$key];
            }
        }
        return $profile;
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }
}
