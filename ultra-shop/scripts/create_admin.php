<?php

declare(strict_types=1);

/*
 * Création d'un administrateur : php scripts/create_admin.php
 * Demande l'e-mail, le prénom, le nom, le mot de passe (saisie masquée si la console le permet)
 * et la ville (Paris par défaut). Réutilise AuthService::createAdmin (mêmes règles que l'inscription).
 * Aucun mot de passe par défaut : il est toujours saisi.
 */

require __DIR__ . '/bootstrap.php';

use App\Core\ValidationException;
use App\Models\Customer;
use App\Models\Geo;
use App\Services\AuthService;

// Console interactive ? À tester avant toute lecture de STDIN (sinon PHP signale des données perdues)
define('STDIN_IS_TTY', function_exists('stream_isatty') && stream_isatty(STDIN));

/** Lit une ligne ; Entrée vide = valeur par défaut. */
function ask(string $label, ?string $default = null): string
{
    echo $label . ($default !== null ? " [{$default}]" : '') . ': ';
    $line = fgets(STDIN);
    if ($line === false) {
        fwrite(STDERR, PHP_EOL . 'Aborted.' . PHP_EOL);
        exit(1);
    }
    $line = trim($line);
    return $line === '' && $default !== null ? $default : $line;
}

/** Saisie masquée : PowerShell sous Windows, stty ailleurs ; sinon saisie visible (avec avertissement). */
function askSecret(string $label): string
{
    echo $label . ': ';
    $interactive = STDIN_IS_TTY;

    if ($interactive && PHP_OS_FAMILY === 'Windows') {
        $ps = '$s = Read-Host -AsSecureString; '
            . '[Runtime.InteropServices.Marshal]::PtrToStringBSTR([Runtime.InteropServices.Marshal]::SecureStringToBSTR($s))';
        $out = shell_exec('powershell.exe -NoProfile -Command "' . $ps . '"');
        if (is_string($out)) {
            return rtrim($out, "\r\n");
        }
    } elseif ($interactive && PHP_OS_FAMILY !== 'Windows') {
        shell_exec('stty -echo');
        $line = fgets(STDIN);
        shell_exec('stty echo');
        echo PHP_EOL;
        if ($line !== false) {
            return rtrim($line, "\r\n");
        }
    } elseif ($interactive) {
        fwrite(STDERR, '(warning: input will be visible) ');
    }

    $line = fgets(STDIN);
    if ($line === false) {
        fwrite(STDERR, PHP_EOL . 'Aborted.' . PHP_EOL);
        exit(1);
    }
    return rtrim($line, "\r\n");
}

function fail(string $message): never
{
    fwrite(STDERR, 'Error: ' . $message . PHP_EOL);
    exit(1);
}

echo 'Create an Ultra administrator' . PHP_EOL . PHP_EOL;

$email = ask('Email');
if ((new Customer())->existsByEmail($email)) {
    fail("an account already exists with the email {$email}.");
}
$firstName = ask('First name');
$lastName = ask('Last name');

$password = askSecret('Password (8 characters minimum)');
if (askSecret('Confirm password') !== $password) {
    fail('passwords do not match.');
}

// Ville : par nom, Paris par défaut ; si plusieurs pays ont une ville de ce nom, on demande le pays
$geo = new Geo();
$cityName = ask('City', 'Paris');
$cities = $geo->findCitiesByName($cityName);
if ($cities === []) {
    fail("city '{$cityName}' not found. Load the reference data (currencies, countries, cities) first.");
}
$city = $cities[0];
if (count($cities) > 1) {
    $isos = array_column($cities, 'country_iso');
    $iso = strtoupper(ask("Several cities named {$cityName}. Country (" . implode(', ', $isos) . ')', $isos[0]));
    $match = array_values(array_filter($cities, static fn (array $c): bool => $c['country_iso'] === $iso));
    if ($match === []) {
        fail("no city '{$cityName}' in country {$iso}.");
    }
    $city = $match[0];
}

try {
    $id = (new AuthService())->createAdmin([
        'email' => $email,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'password' => $password,
        'city_id' => $city['id'],
    ]);
} catch (ValidationException $e) {
    foreach ($e->getFields() as $field => $message) {
        fwrite(STDERR, "  {$field}: {$message}" . PHP_EOL);
    }
    fail($e->getMessage() . '.');
}

echo PHP_EOL . "Administrator #{$id} created: {$email} ({$city['name']}, {$city['country_name']})." . PHP_EOL;
