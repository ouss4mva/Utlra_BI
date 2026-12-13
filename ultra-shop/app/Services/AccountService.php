<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuthException;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Customer;
use App\Models\Geo;

/**
 * Espace client : vue d'ensemble, profil, mot de passe. Ne lit jamais la session (client passé en paramètre).
 * Profil : liste blanche stricte (Customer::PROFILE_COLUMNS) ; role, password_hash, email, loyalty_tier,
 * first_utm_* et created_at ne sont jamais modifiables, même s'ils sont envoyés.
 */
final class AccountService
{
    public const RECENT_ORDERS = 3;

    public function __construct(
        private readonly Customer $customers = new Customer(),
        private readonly Geo $geo = new Geo(),
        private readonly OrderService $orders = new OrderService(),
        private readonly ReturnService $returns = new ReturnService(),
        private readonly LoginThrottleService $throttle = new LoginThrottleService(),
    ) {
    }

    /**
     * Vue d'ensemble : profil (prénom, palier de fidélité...), 3 dernières commandes, nombre de retours en cours.
     * @return array{profile:array<string, mixed>, recent_orders:list<array<string, mixed>>, open_returns:int}
     */
    public function overview(int $customerId): array
    {
        return [
            'profile' => $this->profile($customerId),
            'recent_orders' => $this->orders->listForCustomer($customerId, null, 1, self::RECENT_ORDERS)['items'],
            'open_returns' => $this->returns->openCount($customerId),
        ];
    }

    /**
     * Met à jour le profil (remplacement complet des champs modifiables, comme un PUT).
     * Changer de ville met à jour customers.city_id (le client déménage) ; les commandes gardent leur ville.
     * @param array<string, mixed> $input first_name, last_name, phone, gender, birth_date, marketing_opt_in, country, city_id
     * @return array<string, mixed> profil public à jour
     * @throws ValidationException 422
     */
    public function updateProfile(int $customerId, array $input): array
    {
        $v = Validator::make($input, [
            'first_name' => 'required|string|max:60',
            'last_name' => 'required|string|max:60',
            'phone' => 'string|max:30|regex:/^\+?[0-9][0-9 ().-]{4,28}$/',
            'gender' => 'in:F,M,X',
            'birth_date' => 'date|min_age:18',
            'marketing_opt_in' => 'bool',
            'country' => 'required|regex:/^[A-Za-z]{2}$/',
            'city_id' => 'required|int|min:1',
        ]);
        $fields = $v->firstErrors();
        $data = $v->validated();
        if (!isset($fields['country']) && $this->geo->findCountryByIso((string) $data['country']) === null) {
            $fields['country'] = 'Unknown country.';
        }
        if (!isset($fields['country']) && !isset($fields['city_id'])
            && !$this->geo->cityBelongsToCountry((int) $data['city_id'], (string) $data['country'])) {
            $fields['city_id'] = 'This city is not in the selected country.';
        }
        if ($fields !== []) {
            throw new ValidationException($fields);
        }

        // Seuls ces champs partent vers le modèle : toute autre clé de l'entrée est ignorée
        $this->customers->updateProfile($customerId, [
            'first_name' => (string) $data['first_name'],
            'last_name' => (string) $data['last_name'],
            'phone' => $data['phone'] === null ? null : (string) $data['phone'],
            'gender' => $data['gender'],
            'birth_date' => $data['birth_date'],
            'marketing_opt_in' => in_array($data['marketing_opt_in'], [true, 1, '1', 'true', 'on'], true),
            'city_id' => (int) $data['city_id'],
        ]);
        return $this->profile($customerId);
    }

    /**
     * Change le mot de passe : ancien obligatoire et vérifié ; nouveau de 8 caractères minimum,
     * différent de l'ancien et de l'e-mail. 5 échecs sur l'ancien mot de passe -> blocage de 15 minutes
     * (fichier storage/throttle, clé propre au client). Le contrôleur régénère ensuite la session.
     * @param array<string, mixed> $input current_password, password, password_confirmation
     * @throws ValidationException 422
     * @throws AuthException 429 trop d'échecs
     */
    public function changePassword(int $customerId, array $input): void
    {
        $key = 'password-change|' . $customerId;
        $remaining = $this->throttle->lockedForKey($key);
        if ($remaining > 0) {
            throw AuthException::tooManyAttempts($remaining);
        }

        $v = Validator::make($input, [
            'current_password' => 'required|raw|string',
            'password' => 'required|raw|string|min:8|max:255',
            'password_confirmation' => 'required|raw|same:password',
        ]);
        $fields = $v->firstErrors();
        $customer = $this->customers->findById($customerId) ?? throw HttpException::notFound('Account not found');
        $new = is_string($input['password'] ?? null) ? $input['password'] : '';
        if (!isset($fields['password']) && strcasecmp(trim($new), (string) $customer['email']) === 0) {
            $fields['password'] = 'Must be different from your email address.';
        }
        if ($fields !== []) {
            throw new ValidationException($fields); // format : aucun essai compté
        }

        if (!password_verify((string) $input['current_password'], (string) $customer['password_hash'])) {
            $lock = $this->throttle->recordFailureForKey($key);
            if ($lock > 0) {
                throw AuthException::tooManyAttempts($lock);
            }
            throw new ValidationException(['current_password' => 'Your current password is incorrect.']);
        }
        $this->throttle->clearKey($key);

        if (password_verify($new, (string) $customer['password_hash'])) {
            throw new ValidationException(['password' => 'Must be different from your current password.']);
        }
        $this->customers->updatePasswordHash($customerId, password_hash($new, PASSWORD_BCRYPT));
    }

    /** @return array<string, mixed> */
    private function profile(int $customerId): array
    {
        return $this->customers->findWithGeo($customerId) ?? throw HttpException::notFound('Account not found');
    }
}
