<?php

declare(strict_types=1);

/*
 * Modèle de configuration : copier ce fichier en config/config.php puis l'adapter.
 * config/config.php est ignoré par git : ne jamais y committer de secret.
 */

return [
    'app' => [
        'name' => 'Ultra',
        // true en développement uniquement : affiche le détail des erreurs sur la page 500
        'debug' => false,
        // URL de base. Vide = détection automatique (recommandé).
        // Exemples : 'http://localhost/ultra-shop' (XAMPP) ou 'http://localhost:8000' (php -S)
        'url' => '',
        'timezone' => 'Europe/Paris',
    ],

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'ultra_oltp',
        'user' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],

    'session' => [
        'name' => 'ultra_session',
    ],

    'frontend' => [
        // Développement avec `npm run dev` (rechargement à chaud) : 'http://localhost:5173'
        // Vide = fichiers compilés de public/build (`npm run build`)
        'dev_server' => '',
    ],

    'shipping' => [
        // Frais par pays de livraison, en centimes, dans la devise du pays
        'rates' => [
            'FR' => ['fee' => 490, 'currency' => 'EUR'],
            'DE' => ['fee' => 590, 'currency' => 'EUR'],
            'ES' => ['fee' => 590, 'currency' => 'EUR'],
            'GB' => ['fee' => 499, 'currency' => 'GBP'],
            'US' => ['fee' => 799, 'currency' => 'USD'],
        ],
        // Livraison offerte à partir de ce sous-total après remise (centimes, par devise)
        'free_from' => ['EUR' => 6000, 'GBP' => 5500, 'USD' => 7000],
    ],
];
