<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Autoloader maison : App\Foo\Bar -> app/Foo/Bar.php
 */
final class Autoloader
{
    private static bool $registered = false;

    public static function register(string $appDir, string $prefix = 'App\\'): void
    {
        if (self::$registered) {
            return;
        }
        $appDir = rtrim($appDir, '/\\') . DIRECTORY_SEPARATOR;

        spl_autoload_register(static function (string $class) use ($appDir, $prefix): void {
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return; // pas notre espace de noms
            }
            $relative = substr($class, strlen($prefix));
            $file = $appDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
            if (is_file($file)) {
                require $file;
            }
        });

        self::$registered = true;
    }
}
