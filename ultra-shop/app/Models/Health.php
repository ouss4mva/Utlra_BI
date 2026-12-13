<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Logger;
use Throwable;

/**
 * État technique de l'application (sonde /api/v1/health).
 */
final class Health extends Model
{
    /** true si la base répond ; l'échec est journalisé, jamais propagé. */
    public function databaseIsUp(): bool
    {
        try {
            return (int) $this->fetchValue('SELECT 1') === 1;
        } catch (Throwable $e) {
            Logger::warning('Health check: database down', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Fuseau de la session MySQL et heure de la base (contrôle UTC de scripts/check.php).
     * @return array{time_zone:string, now:string}
     */
    public function clock(): array
    {
        $row = $this->fetchOne('SELECT @@session.time_zone AS tz, NOW() AS now_utc') ?? ['tz' => '', 'now_utc' => ''];
        return ['time_zone' => (string) $row['tz'], 'now' => (string) $row['now_utc']];
    }
}
