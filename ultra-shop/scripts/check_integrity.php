<?php

declare(strict_types=1);

/*
 * Contrôles de cohérence des commandes, retours et avis (pour l'ETL), après des commandes de test ou la génération de données.
 *   php scripts/check_integrity.php
 * Affiche le nombre de violations de chaque contrôle ; code de sortie 1 s'il y en a au moins une.
 * Les requêtes sont dans app/Models/IntegrityCheck.php.
 */

require __DIR__ . '/bootstrap.php';

use App\Models\IntegrityCheck;

$results = (new IntegrityCheck())->run();
$width = max(array_map('strlen', array_keys($results)));
$total = 0;
foreach ($results as $label => $count) {
    $total += $count;
    printf("%s  %-{$width}s  %d%s", $count === 0 ? 'OK  ' : 'FAIL', $label, $count, PHP_EOL);
}
echo PHP_EOL . ($total === 0 ? 'No violation.' : "{$total} violation(s).") . PHP_EOL;
exit($total === 0 ? 0 : 1);
