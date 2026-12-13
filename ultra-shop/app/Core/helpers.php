<?php

declare(strict_types=1);

/*
 * Fonctions globales utilisées surtout dans les vues.
 */

use App\Core\App;
use App\Core\Csrf;

if (!function_exists('e')) {
    /** Échappe toute valeur affichée dans du HTML. */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    /** url('/products') -> "/ultra-shop/products" selon le dossier de base. */
    function url(string $path = '/'): string
    {
        $path = '/' . ltrim($path, '/');
        $base = App::basePath();
        return $path === '/' ? ($base === '' ? '/' : $base . '/') : $base . $path;
    }
}

if (!function_exists('asset')) {
    /** asset('css/app.css') -> "/ultra-shop/assets/css/app.css?v=1702..." */
    function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $file = App::rootPath('public/assets/' . $path);
        $version = is_file($file) ? '?v=' . filemtime($file) : '';
        return url('/assets/' . $path) . $version;
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}
