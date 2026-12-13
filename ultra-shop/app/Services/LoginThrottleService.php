<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Models\Customer;
use RuntimeException;

/**
 * Limitation des échecs, sans table : un fichier JSON par clé dans storage/throttle, nommé sha1(clé).
 *  - connexion : clé « email|ip » (méthodes lockedFor, recordFailure, clear) ;
 *  - changement de mot de passe : clé libre, ex. « password-change|42 » (méthodes *Key).
 * MAX_ATTEMPTS échecs consécutifs -> blocage de LOCK_SECONDS. Un succès remet le compteur à zéro.
 */
final class LoginThrottleService
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_SECONDS = 900; // 15 minutes

    private readonly string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = rtrim($dir ?? App::rootPath('storage/throttle'), '/\\');
    }

    /** Secondes de blocage restantes (0 = connexion autorisée). */
    public function lockedFor(string $email, string $ip): int
    {
        return $this->lockedForKey(self::loginKey($email, $ip));
    }

    /** Enregistre un échec ; renvoie la durée du blocage s'il vient d'être déclenché, sinon 0. */
    public function recordFailure(string $email, string $ip): int
    {
        return $this->recordFailureForKey(self::loginKey($email, $ip));
    }

    public function clear(string $email, string $ip): void
    {
        $this->clearKey(self::loginKey($email, $ip));
    }

    /** Secondes de blocage restantes pour une clé (0 = autorisé). */
    public function lockedForKey(string $key): int
    {
        $state = $this->read($this->file($key));
        return max(0, (int) ($state['locked_until'] ?? 0) - time());
    }

    /** Échec pour une clé ; renvoie la durée du blocage s'il vient d'être déclenché, sinon 0. */
    public function recordFailureForKey(string $key): int
    {
        $locked = 0;
        $this->update($this->file($key), function (array $state) use (&$locked): array {
            $now = time();
            // Échecs trop anciens (plus vieux que la fenêtre) : on repart de zéro
            if (($state['last_failure'] ?? 0) < $now - self::LOCK_SECONDS) {
                $state['failures'] = 0;
            }
            $state['failures'] = (int) ($state['failures'] ?? 0) + 1;
            $state['last_failure'] = $now;

            if ($state['failures'] >= self::MAX_ATTEMPTS) {
                $state['locked_until'] = $now + self::LOCK_SECONDS;
                $state['failures'] = 0;
                $locked = self::LOCK_SECONDS;
            }
            return $state;
        });
        return $locked;
    }

    public function clearKey(string $key): void
    {
        $file = $this->file($key);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /** Même nom de fichier qu'avant l'ajout des clés libres : sha1(email|ip). */
    private static function loginKey(string $email, string $ip): string
    {
        return Customer::normalizeEmail($email) . '|' . $ip;
    }

    private function file(string $key): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . sha1($key) . '.json';
    }

    /** @return array<string, int> */
    private function read(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /** Lecture-modification-écriture sous verrou exclusif (requêtes simultanées). */
    private function update(string $file, callable $change): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new RuntimeException('Cannot create throttle directory');
        }
        $handle = fopen($file, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Cannot open throttle file');
        }
        try {
            flock($handle, LOCK_EX);
            $data = json_decode((string) stream_get_contents($handle), true);
            $state = $change(is_array($data) ? $data : []);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($state, JSON_THROW_ON_ERROR));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
