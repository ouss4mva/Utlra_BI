<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Échec d'authentification : 401 (identifiants invalides) ou 429 (trop de tentatives).
 */
final class AuthException extends HttpException
{
    public const INVALID_CREDENTIALS = 'Invalid email or password';

    public static function invalidCredentials(): self
    {
        return new self(401, self::INVALID_CREDENTIALS);
    }

    public static function tooManyAttempts(int $retryAfterSeconds): self
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));
        return new self(
            429,
            "Too many failed attempts. Please try again in {$minutes} minute" . ($minutes > 1 ? 's' : '') . '.',
            ['Retry-After' => (string) $retryAfterSeconds]
        );
    }
}
