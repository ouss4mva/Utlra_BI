<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Journal d'audit de l'administration : storage/logs/admin_audit.log, une ligne JSON par action réussie.
 *   {"at":"2026-12-14T10:05:00Z","admin_id":1,"action":"order.ship","entity":"order","id":42,"before":{...},"after":{...}}
 * Seulement des résumés (statuts, montants, stock) : aucune donnée sensible. Les clés suspectes sont retirées par précaution.
 */
final class AuditLog
{
    /** Clés jamais écrites, quel que soit l'appelant */
    private const FORBIDDEN = ['password', 'password_hash', 'hash', 'token', 'csrf', 'secret', 'email', 'phone', 'address'];

    private static ?string $file = null;

    public static function init(string $file): void
    {
        self::$file = $file;
    }

    /**
     * @param array<string, mixed> $before état avant (résumé)
     * @param array<string, mixed> $after  état après (résumé)
     */
    public static function record(int $adminId, string $action, string $entity, int $entityId, array $before = [], array $after = []): void
    {
        $line = json_encode([
            'at' => gmdate('Y-m-d\TH:i:s\Z'),
            'admin_id' => $adminId,
            'action' => $action,
            'entity' => $entity,
            'id' => $entityId,
            'before' => (object) self::clean($before),
            'after' => (object) self::clean($after),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) . PHP_EOL;

        $file = self::$file;
        if ($file !== null && (is_dir(dirname($file)) || @mkdir(dirname($file), 0775, true))
            && @file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== false) {
            return;
        }
        Logger::warning('Admin audit log not writable', ['action' => $action, 'entity' => $entity, 'id' => $entityId]);
    }

    /** Chemin du journal (tests, scripts). */
    public static function file(): ?string
    {
        return self::$file;
    }

    /** @param array<string, mixed> $data */
    private static function clean(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::FORBIDDEN, true)) {
                continue;
            }
            $out[$key] = is_array($value) ? self::clean($value) : (is_scalar($value) || $value === null ? $value : null);
        }
        return $out;
    }
}
