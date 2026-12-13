<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Configuration chargée depuis config/config.php, lue en notation pointée : Config::get('db.host').
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            throw new RuntimeException(
                'Missing configuration file config/config.php: copy config/config.example.php and edit it.'
            );
        }
        $items = require $file;
        if (!is_array($items)) {
            throw new RuntimeException('config/config.php must return an array.');
        }
        self::$items = $items;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    /** Surcharge à chaud (scripts CLI, tests). */
    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    public static function debug(): bool
    {
        return (bool) self::get('app.debug', false);
    }
}
