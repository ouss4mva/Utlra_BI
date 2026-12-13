<?php

declare(strict_types=1);

/*
 * Contrôleur frontal unique : toutes les requêtes passent par ici.
 */

// Serveur intégré (php -S ... public/index.php) : servir directement les fichiers statiques
if (PHP_SAPI === 'cli-server') {
    $file = realpath(__DIR__ . rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)));
    if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && $file !== __FILE__) {
        return false;
    }
}

require dirname(__DIR__) . '/app/Core/Autoloader.php';

App\Core\Autoloader::register(dirname(__DIR__) . '/app');
App\Core\App::bootstrap(dirname(__DIR__));
App\Core\App::run();
