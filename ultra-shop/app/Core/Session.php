<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session PHP sécurisée, démarrée à la première utilisation (jamais en CLI),
 * avec messages flash (lus une seule fois).
 */
final class Session
{
    private const FLASH_KEY = '_flash';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }

        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        $secure = ($https !== '' && $https !== 'off') || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
        $path = App::basePath() !== '' ? App::basePath() . '/' : '/';

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name((string) Config::get('session.name', 'ultra_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $path,
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Une session est-elle ouverte ou annoncée par un cookie ? (évite d'en créer une pour rien) */
    public static function exists(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE
            || isset($_COOKIE[(string) Config::get('session.name', 'ultra_session')]);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        self::start();
        return array_key_exists($key, $_SESSION);
    }

    public static function forget(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    /** À appeler à la connexion / déconnexion (anti fixation de session). */
    public static function regenerate(): void
    {
        self::start();
        session_regenerate_id(true);
    }

    public static function destroy(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'secure' => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        unset($_COOKIE[session_name()]);
    }

    /** Message flash : type success|error|info */
    public static function flash(string $type, string $message): void
    {
        self::start();
        $_SESSION[self::FLASH_KEY][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string, message:string}> messages en attente (puis effacés) */
    public static function pullFlashes(): array
    {
        if (!self::exists()) {
            return []; // pas de session : inutile d'en créer une
        }
        self::start();
        $messages = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);
        return is_array($messages) ? $messages : [];
    }
}
