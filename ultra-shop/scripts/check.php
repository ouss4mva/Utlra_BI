<?php

declare(strict_types=1);

/*
 * Vérification en ligne de commande : php scripts/check.php
 * Montre que les scripts réutilisent le même code (Config, Database, Models) que le web.
 */

require __DIR__ . '/bootstrap.php';

use App\Core\Config;
use App\Models\Geo;
use App\Models\Health;

echo 'App      : ' . Config::get('app.name') . PHP_EOL;
echo 'Database : ' . Config::get('db.name') . ' @ ' . Config::get('db.host') . PHP_EOL;

if (!(new Health())->databaseIsUp()) {
    fwrite(STDERR, 'Status   : DOWN (see storage/logs)' . PHP_EOL);
    exit(1);
}
echo 'Status   : up' . PHP_EOL;

$countries = (new Geo())->countries();
echo 'Countries: ' . count($countries) . PHP_EOL;
foreach ($countries as $c) {
    $cities = (new Geo())->citiesByCountryIso($c['iso_code']);
    printf("  %s  %-20s %s  %d cities\n", $c['iso_code'], $c['name'], $c['currency_code'], count($cities));
}
