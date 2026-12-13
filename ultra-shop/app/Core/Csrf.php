<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Jeton CSRF par session. Vérifié depuis le champ "_csrf" ou l'en-tête X-CSRF-Token.
 * (Pas encore branché : un middleware l'appliquera aux POST/PUT/DELETE.)
 */
final class Csrf
{
    public const FIELD = '_csrf';
    public const HEADER = 'X-CSRF-Token';
    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    /** Champ caché à placer dans chaque formulaire POST. */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e(self::token()) . '">';
    }

    public static function verify(Request $request): bool
    {
        $sent = $request->header(self::HEADER) ?? $request->input(self::FIELD);
        return self::check(is_string($sent) ? $sent : null);
    }

    public static function check(?string $token): bool
    {
        $expected = Session::get(self::SESSION_KEY);
        return is_string($expected) && $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    /** Nouveau jeton (après connexion par exemple). */
    public static function rotate(): string
    {
        Session::forget(self::SESSION_KEY);
        return self::token();
    }
}
