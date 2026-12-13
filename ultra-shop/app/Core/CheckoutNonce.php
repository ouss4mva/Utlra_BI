<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Jetons à usage unique du passage de commande (anti double envoi), gardés en session.
 * Un jeton est émis à l'affichage de /checkout et consommé par la commande qu'il a créée :
 * s'il revient (double clic, rechargement), on renvoie cette commande au lieu d'en créer une autre.
 * Deux requêtes simultanées de la même session sont sérialisées par le verrou du fichier de session PHP.
 */
final class CheckoutNonce
{
    private const KEY = 'checkout_nonces';
    private const MAX = 10;

    public static function issue(): string
    {
        $nonce = bin2hex(random_bytes(16));
        $all = self::all();
        $all[$nonce] = 0;
        Session::set(self::KEY, array_slice($all, -self::MAX, null, true));
        return $nonce;
    }

    /** null : jeton inconnu ; 0 : pas encore utilisé ; > 0 : identifiant de la commande déjà créée. */
    public static function orderFor(mixed $nonce): ?int
    {
        return is_string($nonce) && preg_match('/^[a-f0-9]{32}$/', $nonce) ? (self::all()[$nonce] ?? null) : null;
    }

    public static function consume(string $nonce, int $orderId): void
    {
        $all = self::all();
        $all[$nonce] = $orderId;
        Session::set(self::KEY, $all);
    }

    /** @return array<string, int> */
    private static function all(): array
    {
        $all = Session::get(self::KEY, []);
        return is_array($all) ? array_filter($all, 'is_int') : [];
    }
}
