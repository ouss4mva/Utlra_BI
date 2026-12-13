<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Currency;

/**
 * Devise d'affichage des prix.
 * current() : choix du visiteur (session) s'il est valide, sinon devise du pays du client connecté,
 * sinon EUR. Devises valides : celles de la table currencies (lue une fois par requête).
 */
final class CurrencyContext
{
    public const SESSION_KEY = 'currency';
    public const DEFAULT = 'EUR';

    /** @var list<array{code:string, name:string, rate_to_eur:string}>|null table currencies, lue une fois par requête */
    private static ?array $all = null;

    public function __construct(private readonly Currency $currencies = new Currency())
    {
    }

    public function current(): string
    {
        // Pas de cookie de session : rien n'a été choisi, inutile d'ouvrir une session
        $chosen = Session::exists() ? Session::get(self::SESSION_KEY) : null;
        if (is_string($chosen) && $this->isValid($chosen)) {
            return $chosen;
        }
        $fromCountry = Auth::currency(); // EUR pour un visiteur
        return $this->isValid($fromCountry) ? $fromCountry : self::DEFAULT;
    }

    /** Choix du visiteur, gardé en session. @throws ValidationException 422 si la devise n'est pas vendue */
    public function choose(mixed $code): string
    {
        $code = $this->validated($code);
        Session::set(self::SESSION_KEY, $code);
        return $code;
    }

    /**
     * Devise demandée explicitement (?currency=GBP de l'API), sans toucher à la session.
     * null ou "" : devise courante. @throws ValidationException 422 si la devise n'est pas vendue
     */
    public function resolve(mixed $requested): string
    {
        return $requested === null || $requested === '' ? $this->current() : $this->validated($requested);
    }

    /** @return list<array{code:string, name:string}> */
    public function available(): array
    {
        return array_map(static fn (array $c): array => ['code' => $c['code'], 'name' => $c['name']], $this->all());
    }

    public function isValid(string $code): bool
    {
        return in_array($code, $this->codes(), true);
    }

    private function validated(mixed $code): string
    {
        $code = is_string($code) ? strtoupper(trim($code)) : '';
        if (!$this->isValid($code)) {
            throw new ValidationException(['currency' => 'Unsupported currency.']);
        }
        return $code;
    }

    /** @return list<string> */
    private function codes(): array
    {
        return array_map(static fn (array $c): string => $c['code'], $this->all());
    }

    private function all(): array
    {
        return self::$all ??= $this->currencies->all();
    }
}
