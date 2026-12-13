<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\AuthException;
use App\Core\Utm;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Customer;
use App\Models\Geo;
use PDOException;

/**
 * Inscription, connexion, déconnexion. Utilisé à l'identique par les pages, l'API et les scripts CLI.
 */
final class AuthService
{
    /** Hash bcrypt d'une valeur aléatoire : comparaison à temps constant quand l'e-mail est inconnu. */
    private const DUMMY_HASH = '$2y$10$7hfUm8ELls5urUxtjG5K5u3if65AVMjPdYf4mIdID2OeWKA0bkn26';

    private const PASSWORD_RULES = 'required|raw|string|min:8|max:255|different:email';

    public function __construct(
        private readonly Customer $customers = new Customer(),
        private readonly Geo $geo = new Geo(),
        private readonly LoginThrottleService $throttle = new LoginThrottleService(),
    ) {
    }

    /**
     * Inscription d'un client, puis connexion.
     * @param array<string, mixed> $input données du formulaire ou du JSON
     * @return array<string, mixed> profil public
     * @throws ValidationException 422 (champs invalides) ou 409 (e-mail déjà utilisé)
     */
    public function register(array $input): array
    {
        $v = Validator::make($input, [
            'first_name' => 'required|string|max:60',
            'last_name' => 'required|string|max:60',
            'email' => 'required|email|max:150',
            'password' => self::PASSWORD_RULES,
            'password_confirmation' => 'required|raw|same:password',
            'country' => 'required|regex:/^[A-Za-z]{2}$/',
            'city' => 'required|int',
            'gender' => 'in:F,M,X',
            'birth_date' => 'date|min_age:18',
            'marketing_opt_in' => 'bool',
        ]);
        $fields = $v->firstErrors();
        $data = $v->validated();

        // Règles qui demandent la base : pays existant, ville du pays
        if (!isset($fields['country']) && $this->geo->findCountryByIso((string) $data['country']) === null) {
            $fields['country'] = 'Unknown country.';
        }
        if (!isset($fields['country']) && !isset($fields['city'])
            &&!$this->geo->cityBelongsToCountry((int) $data['city'], (string) $data['country'])) {
            $fields['city'] = 'This city is not in the selected country.';
        }
        if ($fields !== []) {
            throw new ValidationException($fields);
        }

        $this->assertEmailAvailable((string) $data['email']);

        $firstUtm = Utm::first(); // jamais depuis le formulaire
        $id = $this->insert([
            'city_id' => (int) $data['city'],
            'first_name' => (string) $data['first_name'],
            'last_name' => (string) $data['last_name'],
            'email' => (string) $data['email'],
            'password_hash' => password_hash((string) $input['password'], PASSWORD_BCRYPT),
            'role' => 'customer',
            'gender' => $data['gender'],
            'birth_date' => $data['birth_date'],
            'marketing_opt_in' => in_array($data['marketing_opt_in'], [true, 1, '1', 'true', 'on'], true),
            'first_utm_source' => $firstUtm['source'] ?? null,
            'first_utm_campaign' => $firstUtm['campaign'] ?? null,
        ]);

        Auth::login($id);
        return $this->profile($id);
    }

    /**
     * Connexion. Même message pour un e-mail inconnu et un mauvais mot de passe.
     * @return array<string, mixed> profil public
     * @throws AuthException 401 (identifiants invalides) ou 429 (trop de tentatives)
     */
    public function login(string $email, string $password, string $ip): array
    {
        $email = Customer::normalizeEmail($email);
        if ($email === '' || $password === '') {
            throw new ValidationException(array_filter([
                'email' => $email === '' ? 'This field is required.' : null,
                'password' => $password === '' ? 'This field is required.' : null,
            ]));
        }

        $remaining = $this->throttle->lockedFor($email, $ip);
        if ($remaining > 0) {
            throw AuthException::tooManyAttempts($remaining);
        }

        $customer = $this->customers->findByEmail($email);
        // password_verify est appelé même si l'e-mail est inconnu (temps de réponse identique)
        $valid = password_verify($password, (string) ($customer['password_hash'] ?? self::DUMMY_HASH));

        if ($customer === null || !$valid) {
            $lock = $this->throttle->recordFailure($email, $ip);
            throw $lock > 0 ? AuthException::tooManyAttempts($lock) : AuthException::invalidCredentials();
        }

        $this->throttle->clear($email, $ip);
        $id = (int) $customer['customer_id'];
        if (password_needs_rehash((string) $customer['password_hash'], PASSWORD_BCRYPT)) {
            $this->customers->updatePasswordHash($id, password_hash($password, PASSWORD_BCRYPT));
        }

        Auth::login($id); // session_regenerate_id(true) ; la session ne garde que customer_id
        return $this->profile($id);
    }

    /** Détruit la session et le cookie de session. */
    public function logout(): void
    {
        Auth::logout();
    }

    /**
     * Création d'un administrateur (scripts/create_admin.php). Pas de connexion, pas d'UTM.
     * @param array{email:string, first_name:string, last_name:string, password:string, city_id:int} $input
     * @throws ValidationException
     */
    public function createAdmin(array $input): int
    {
        $v = Validator::make($input, [
            'first_name' => 'required|string|max:60',
            'last_name' => 'required|string|max:60',
            'email' => 'required|email|max:150',
            'password' => self::PASSWORD_RULES,
            'city_id' => 'required|int|min:1',
        ]);
        if ($v->fails()) {
            throw new ValidationException($v->firstErrors());
        }
        $data = $v->validated();
        $this->assertEmailAvailable((string) $data['email']);

        return $this->insert([
            'city_id' => (int) $data['city_id'],
            'first_name' => (string) $data['first_name'],
            'last_name' => (string) $data['last_name'],
            'email' => (string) $data['email'],
            'password_hash' => password_hash((string) $input['password'], PASSWORD_BCRYPT),
            'role' => 'admin',
        ]);
    }

    private function assertEmailAvailable(string $email): void
    {
        if ($this->customers->existsByEmail($email)) {
            throw self::emailTaken();
        }
    }

    /** Insertion ; une course entre deux inscriptions identiques donne aussi 409. */
    private function insert(array $data): int
    {
        try {
            return $this->customers->create($data);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) { // doublon sur uq_customers_email
                throw self::emailTaken();
            }
            throw $e;
        }
    }

    private static function emailTaken(): ValidationException
    {
        return ValidationException::conflict(
            'email',
            'An account already exists with this email address.',
            'Email already in use'
        );
    }

    /** @return array<string, mixed> */
    private function profile(int $id): array
    {
        return $this->customers->findWithGeo($id) ?? [];
    }
}
