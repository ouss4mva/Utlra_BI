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
}
