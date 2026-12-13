<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Jeton CSRF par session. Vérifié par CsrfMiddleware depuis l'en-tête X-CSRF-Token
 * (ou le champ "_csrf" d'un formulaire classique).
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
