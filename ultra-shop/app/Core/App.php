<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\UtmMiddleware;
use Throwable;

/**
 * Point d'entrée de l'application.
 *  - bootstrap() : noyau commun au web et à la ligne de commande (config, erreurs, journal, vues)
 *  - run()       : cycle web Request -> Router -> Response
 */
final class App
{
    private static string $root = '';
    private static string $basePath = '';

    public static function bootstrap(string $root): void
    {
        self::$root = rtrim($root, '/\\');
        require_once __DIR__ . '/helpers.php';

        Logger::init(self::$root . '/storage/logs');
        AuditLog::init(self::$root . '/storage/logs/admin_audit.log');
        View::init(self::$root . '/app/Views');
        ErrorHandler::register();

        Config::load(self::$root . '/config/config.php');
        // UTC partout : PHP ici, session MySQL dans Database::connect() (dates de la base et du code comparables)
        date_default_timezone_set('UTC');
        self::$basePath = self::configuredBasePath() ?? '';
    }

    public static function run(): void
    {
        $level = ob_get_level();
        ob_start(); // toute sortie parasite est jetée : la Response est la seule sortie
        $request = null;

        try {
            $request = Request::fromGlobals(self::configuredBasePath());
            self::$basePath = $request->basePath();
            ErrorHandler::setRequest($request);

            $router = new Router();
            $router->alias('auth', AuthMiddleware::class);
            $router->alias('guest', GuestMiddleware::class);
            $router->alias('admin', AdminMiddleware::class);
            $router->alias('csrf', CsrfMiddleware::class);
            $router->alias('utm', UtmMiddleware::class);
            // API d'abord : la route des pages (React) attrape toutes les autres URL
            (require self::$root . '/routes/api.php')($router);
            (require self::$root . '/routes/web.php')($router);

            $response = $router->dispatch($request);
        } catch (Throwable $e) {
            $response = ErrorHandler::render($e, $request);
        }
        if (Config::debug()) {
            // Mode debug : nombre de requêtes SQL de la requête (contrôle des requêtes dans les boucles)
            $response = $response->withHeader('X-Debug-Queries', (string) Database::instance()->queryCount());
        }

        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        $response->send($request?->method() !== 'HEAD');
    }


    public static function rootPath(string $path = ''): string
    {
        return self::$root . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }

    /** Dossier de base de l'URL ("" à la racine, "/ultra-shop" dans un sous-dossier). */
    public static function basePath(): string
    {
        return self::$basePath;
    }

    /** Chemin tiré de app.url s'il est renseigné, sinon null (détection automatique). */
    private static function configuredBasePath(): ?string
    {
        $url = trim((string) Config::get('app.url', ''));
        if ($url === '') {
            return null;
        }
        return rtrim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');
    }
}
