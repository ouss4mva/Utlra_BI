<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Slugs d'URL : minuscules ASCII, chiffres et tirets ("Veste Été Légère" -> "veste-ete-legere").
 * Fonctions pures (tests/run.php) ; l'unicité est vérifiée par un rappel fourni par l'appelant.
 */
final class Slug
{
    public const MAX_LENGTH = 180; // products.slug VARCHAR(180)
    private const BASE_MAX = 170;  // place pour un suffixe "-12345"

    /** Lettres accentuées courantes -> ASCII (sans dépendre de l'extension intl ni d'iconv) */
    private const ASCII = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae',
        'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'œ' => 'oe',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
        '&' => ' and ', "'" => '', '’' => '',
    ];

    /** Slug de base d'un nom ; "product" si le nom ne contient aucune lettre ni chiffre utilisable. */
    public static function from(string $text): string
    {
        $text = strtr(mb_strtolower(trim($text), 'UTF-8'), self::ASCII);
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim(substr(trim($text, '-'), 0, self::BASE_MAX), '-');
        return $text === '' ? 'product' : $text;
    }

    /**
     * Premier slug libre : base, base-2, base-3...
     * @param callable(string):bool $exists vrai si le slug est déjà pris
     */
    public static function unique(string $base, callable $exists): string
    {
        $slug = $base;
        for ($n = 2; $exists($slug); $n++) {
            $slug = $base . '-' . $n;
        }
        return $slug;
    }
}
