<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use Throwable;

/**
 * Rendu des vues PHP de app/Views avec un layout.
 * Les vues n'affichent que les données reçues ; toute sortie passe par e().
 */
final class View
{
    public const DEFAULT_LAYOUT = 'layouts/main';

    private static ?string $viewsDir = null;

    public static function init(string $viewsDir): void
    {
        self::$viewsDir = rtrim($viewsDir, '/\\');
    }

    /**
     * Rend une vue, puis l'insère dans le layout (variable $content).
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = [], ?string $layout = self::DEFAULT_LAYOUT): string
    {
        $data += ['appName' => (string) Config::get('app.name', 'Ultra')]; // données communes
        $content = self::renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::renderFile($layout, $data + ['content' => $content]);
    }

    /**
     * Fragment réutilisable, sans layout : <?= View::partial('partials/nav') ?>
     * @param array<string, mixed> $data
     */
    public static function partial(string $template, array $data = []): string
    {
        return self::renderFile($template, $data);
    }

    public static function exists(string $template): bool
    {
        return is_file(self::path($template));
    }

    /** @param array<string, mixed> $data */
    private static function renderFile(string $template, array $data): string
    {
        $file = self::path($template);
        if (!is_file($file)) {
            throw new InvalidArgumentException("View not found: {$template}");
        }

        $level = ob_get_level();
        ob_start();
        try {
            (static function (string $__file, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__file;
            })($file, $data);
            return (string) ob_get_clean();
        } catch (Throwable $e) {
            // Abandonne la sortie partielle avant de propager l'erreur
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }
    }

    private static function path(string $template): string
    {
        if (!preg_match('#^[A-Za-z0-9_\-/]+$#', $template) || str_contains($template, '..')) {
            throw new InvalidArgumentException("Invalid view name: {$template}");
        }
        $dir = self::$viewsDir ?? dirname(__DIR__) . '/Views';
        return $dir . '/' . $template . '.php';
    }
}
