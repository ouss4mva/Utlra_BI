<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Customer;

/**
 * Client connecté. La session ne contient que customer_id ;
 * le profil est relu en base une fois par requête (un changement de rôle s'applique tout de suite).
 * Le profil renvoyé ne contient jamais password_hash.
 */
final class Auth
{
    private const SESSION_KEY = 'customer_id';
    private const DEFAULT_CURRENCY = 'EUR';

    /** @var array<string, mixed>|null */
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    /** @return array<string, mixed>|null profil public (Customer::publicProfile) avec ville, pays et devise */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $id = self::sessionId();
        if ($id === null) {
            return self::$user = null;
        }
        self::$user = (new Customer())->findWithGeo($id);
        if (self::$user === null) {
            Session::forget(self::SESSION_KEY); // compte supprimé entre-temps
        }
        return self::$user;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? null) === 'admin';
    }

    /** Devise du pays du client connecté, sinon EUR. */
    public static function currency(): string
    {
        $code = self::user()['currency_code'] ?? null;
        return is_string($code) && $code !== '' ? $code : self::DEFAULT_CURRENCY;
    }

    /** Ouvre la session du client : nouvel identifiant de session et nouveau jeton CSRF. */
    public static function login(int $customerId): void
    {
        Session::regenerate();
        Session::set(self::SESSION_KEY, $customerId);
        Csrf::rotate();
        self::forgetCache();
    }

    /** Détruit la session et son cookie. */
    public static function logout(): void
    {
        Session::destroy();
        self::forgetCache();
    }

    public static function forgetCache(): void
    {
        self::$user = null;
        self::$loaded = false;
    }

    /** customer_id de la session, sans démarrer de session pour un visiteur sans cookie. */
    private static function sessionId(): ?int
    {
        if (!Session::exists()) {
            return null;
        }
        $id = Session::get(self::SESSION_KEY);
        return is_int($id) && $id > 0 ? $id : null;
    }
}
