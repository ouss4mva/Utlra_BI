<?php

declare(strict_types=1);

/*
 * Contrôles de cohérence des commandes, retours, avis, codes promo et catalogue (pour l'ETL),
 * après des commandes de test, des actions admin ou la génération de données.
 *   php scripts/check_integrity.php
 * Affiche le nombre de violations de chaque contrôle ; code de sortie 1 s'il y en a au moins une.
 * Les avertissements (WARN) sont affichés mais ne changent pas le code de sortie.
 * Les requêtes sont dans app/Models/IntegrityCheck.php.
 */

require __DIR__ . '/bootstrap.php';

use App\Models\IntegrityCheck;

$check = new IntegrityCheck();
$results = $check->run();
$warnings = $check->warnings();
$width = max(array_map('strlen', array_keys($results + $warnings)));
$total = 0;
foreach ($results as $label => $count) {
    $total += $count;
    printf("%s  %-{$width}s  %d%s", $count === 0 ? 'OK  ' : 'FAIL', $label, $count, PHP_EOL);
}
$warned = 0;
foreach ($warnings as $label => $count) {
    $warned += $count;
    printf("%s  %-{$width}s  %d%s", $count === 0 ? 'OK  ' : 'WARN', $label, $count, PHP_EOL);
}
echo PHP_EOL . ($total === 0 ? 'No violation.' : "{$total} violation(s).")
    . ($warned > 0 ? " {$warned} warning(s)." : '') . PHP_EOL;
exit($total === 0 ? 0 : 1);
