<?php

declare(strict_types=1);

/*
 * Configuration du conteneur Docker : le Dockerfile la copie en config/config.php dans l'image.
 * Aucun secret ici : les valeurs viennent des variables d'environnement, définies dans le fichier .env
 * (ignoré par git, modèle : .env.example) et transmises par docker-compose.yml.
 * Tout le reste (frais de port, transporteurs, retours...) reprend config.example.php :
 * une seule source à maintenir.
 */

$env = static function (string $name, string $default = ''): string {
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
};
$flag = static fn (string $name, bool $default): bool
    => filter_var($env($name, $default ? 'true' : 'false'), FILTER_VALIDATE_BOOL);

$config = require __DIR__ . '/config.example.php';

$config['app']['debug'] = $flag('ULTRA_DEBUG', false);
$config['app']['url'] = $env('ULTRA_APP_URL');

$config['db'] = array_merge($config['db'], [
    'host' => $env('ULTRA_DB_HOST', 'db'),
    'port' => (int) $env('ULTRA_DB_PORT', '3306'),
    'name' => $env('ULTRA_DB_NAME', 'ultra_oltp'),
    'user' => $env('ULTRA_DB_USER', 'ultra'),
    'password' => $env('ULTRA_DB_PASSWORD'),
]);

$config['demo_payments'] = $flag('ULTRA_DEMO_PAYMENTS', true);

// Vides = paiements simulés ; remplis (bac à sable PayPal) = card et paypal passent par PayPal
$config['paypal'] = array_merge($config['paypal'], [
    'mode' => $env('PAYPAL_MODE', 'sandbox'),
    'client_id' => $env('PAYPAL_CLIENT_ID'),
    'secret' => $env('PAYPAL_SECRET'),
]);

// Générateur de données : photos des produits (Pexels)
$config['pexels'] = ['api_key' => $env('PEXELS_API_KEY')];

return $config;
