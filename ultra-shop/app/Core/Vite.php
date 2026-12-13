<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Fichiers du frontend React (dossier frontend/, compilé par Vite).
 *  - Développement (config frontend.dev_server renseigné) : modules servis par `npm run dev`
 *  - Production : public/build, d'après le manifest généré par `npm run build`
 */
final class Vite
{
    public const ENTRY = 'src/main.jsx';
    private const BUILD_DIR = 'build';

    /** URL du serveur Vite ("" = utiliser les fichiers compilés). */
    public static function devServer(): string
    {
        return rtrim(trim((string) Config::get('frontend.dev_server', '')), '/');
    }

    /**
     * Balises à inclure dans la coquille HTML.
     * @return array{dev:bool, scripts:list<string>, styles:list<string>, refresh:?string}|null
     *         null si le frontend n'est pas compilé
     */
    public static function assets(): ?array
    {
        $dev = self::devServer();
        if ($dev !== '') {
            return [
                'dev' => true,
                'scripts' => [$dev . '/@vite/client', $dev . '/' . self::ENTRY],
                'styles' => [],
                'refresh' => $dev . '/@react-refresh', // rechargement à chaud de React
            ];
        }

        $entry = self::manifest()[self::ENTRY] ?? null;
        if (!is_array($entry) || !is_string($entry['file'] ?? null)) {
            return null;
        }
        return [
            'dev' => false,
            'scripts' => [self::buildUrl($entry['file'])],
            'styles' => array_map(self::buildUrl(...), array_values(array_filter((array) ($entry['css'] ?? []), 'is_string'))),
            'refresh' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function manifest(): array
    {
        $file = App::rootPath('public/' . self::BUILD_DIR . '/.vite/manifest.json');
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private static function buildUrl(string $file): string
    {
        return url('/' . self::BUILD_DIR . '/' . ltrim($file, '/'));
    }
}
