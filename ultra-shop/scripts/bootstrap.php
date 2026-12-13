<?php

declare(strict_types=1);

/*
 * Charge le noyau pour la ligne de commande, sans requête web.
 * Usage dans un script :  require __DIR__ . '/bootstrap.php';
 * Ensuite Models et Services s'utilisent comme dans les contrôleurs.
 */


if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/Core/Autoloader.php';

App\Core\Autoloader::register(dirname(__DIR__) . '/app');
App\Core\App::bootstrap(dirname(__DIR__));
