<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Paramètres UTM (utm_source, utm_medium, utm_campaign).
 *  - Première visite : cookie ultra_utm_first (90 jours), posé une seule fois -> customers.first_utm_*
 *  - Dernière visite : session utm_last, écrasée à chaque visite avec UTM -> orders.utm_* (prompt commande)
 * Les valeurs sont toujours nettoyées, à l'écriture comme à la lecture (le cookie vient du client).
 */
final class Utm
{
    public const FIRST_COOKIE = 'ultra_utm_first';
    public const LAST_SESSION_KEY = 'utm_last';
    private const KEYS = ['source', 'medium', 'campaign'];
    private const MAX_LENGTH = 100;
    private const COOKIE_DAYS = 90;

    /** Minuscules, lettres, chiffres, point, tiret, underscore, 100 caractères max. Vide -> null. */
    public static function clean(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = preg_replace('/[^a-z0-9._-]/', '', strtolower(trim($value))) ?? '';
        $value = substr($value, 0, self::MAX_LENGTH);
        return $value === '' ? null : $value;
    }

    /**
     * UTM présents dans une query string, nettoyés.
     * @param array<string, mixed> $query
     * @return array{source:?string, medium:?string, campaign:?string}|null null si aucun paramètre exploitable
     */
    public static function fromQuery(array $query): ?array
    {
        $utm = [];
        foreach (self::KEYS as $key) {
            $utm[$key] = self::clean($query['utm_' . $key] ?? null);
        }
        return array_filter($utm) === [] ? null : $utm;
    }

    /** Enregistre la visite (appelé par UtmMiddleware sur les GET de pages). */
    public static function capture(Request $request): void
    {
        $utm = self::fromQuery($request->query());
        if ($utm === null) {
            return;
        }

        // Dernière visite : toujours écrasée
        Session::set(self::LAST_SESSION_KEY, $utm);

        // Première visite : seulement si le cookie n'existe pas encore
        if (!isset($_COOKIE[self::FIRST_COOKIE])) {
            $value = json_encode($utm + ['captured_at' => date('c')], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            setcookie(self::FIRST_COOKIE, $value, [
                'expires' => time() + self::COOKIE_DAYS * 86400,
                'path' => App::basePath() !== '' ? App::basePath() . '/' : '/',
                'secure' => $request->isSecure(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            $_COOKIE[self::FIRST_COOKIE] = $value; // visible dès cette requête
        }
    }

    /** @return array{source:?string, medium:?string, campaign:?string}|null */
    public static function first(): ?array
    {
        $raw = $_COOKIE[self::FIRST_COOKIE] ?? null;
        if (!is_string($raw)) {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? self::normalize($data) : null;
    }

    /** @return array{source:?string, medium:?string, campaign:?string}|null */
    public static function last(): ?array
    {
        if (!Session::exists()) {
            return null;
        }
        $data = Session::get(self::LAST_SESSION_KEY);
        return is_array($data) ? self::normalize($data) : null;
    }

    private static function normalize(array $data): ?array
    {
        $utm = [];
        foreach (self::KEYS as $key) {
            $utm[$key] = self::clean($data[$key] ?? null);
        }
        return array_filter($utm) === [] ? null : $utm;
    }
}
