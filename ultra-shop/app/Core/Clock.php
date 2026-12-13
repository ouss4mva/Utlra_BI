<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Dates en UTC (PHP et session MySQL sont en UTC, voir App::bootstrap et Database::connect).
 * L'API renvoie les dates en ISO 8601 avec "Z" : le navigateur les affiche dans le fuseau du client.
 */
final class Clock
{
    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** "2026-12-13 10:05:00" (DATETIME de la base, UTC) -> objet date UTC. */
    public static function fromDb(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /** DATETIME de la base -> "2026-12-13T10:05:00Z" ; null reste null. */
    public static function iso(?string $value): ?string
    {
        return $value === null || $value === '' ? null : self::fromDb($value)->format('Y-m-d\TH:i:s\Z');
    }

    public static function isoOf(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
