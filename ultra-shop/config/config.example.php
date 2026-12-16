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
        // Fuseau : toujours UTC (PHP et session MySQL), imposé par le noyau ; l'affichage local est fait par le navigateur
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
        // Transporteurs proposés à l'admin lors de l'expédition
        'carriers' => ['Colissimo', 'DHL', 'UPS', 'Royal Mail', 'FedEx'],
    ],

    'returns' => [
        // Délai de retour en jours après shipments.delivered_at (limite incluse)
        'window_days' => 30,
    ],

    // Paiements de démonstration : liste "Simulation result" (approved / declined) sur la page de commande.
    // Mettre false en production. Aucun numéro de carte n'est jamais demandé ni enregistré.
    'demo_payments' => true,

    // PayPal REST, bac à sable gratuit (developer.paypal.com > Apps & Credentials > Sandbox).
    // Vide = paiements simulés. Rempli = card et paypal passent par PayPal (cartes Visa / Mastercard de test comprises).
    // Ne jamais committer ces valeurs : config/config.php est ignoré par git.
    'paypal' => [
        'mode' => 'sandbox',
        'client_id' => '',
        'secret' => '',
    ],

    // Générateur de données uniquement : photos des produits cherchées sur Pexels (clé gratuite : pexels.com/api).
    // Vide = pas de photo (l'interface affiche son visuel de remplacement). Ne jamais committer cette valeur.
    'pexels' => [
        'api_key' => '',
    ],
];
