<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Validation simple des entrées.
 *   $v = Validator::make($data, ['email' => 'required|email|max:150', 'qty' => 'required|int|min:1']);
 *   if ($v->fails()) { $v->errors(); }  else { $v->validated(); }
 *
 * Règles : required, string, int, numeric, decimal (2 décimales max), email, min:n, max:n
 * (longueur pour un texte, valeur pour un nombre), in:a,b,c, regex:/.../, date (AAAA-MM-JJ), bool,
 * same:champ, different:champ (sans tenir compte de la casse), min_age:n (date de naissance),
 * raw (valeur non nettoyée par trim : mots de passe).
 */
final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $validated = [];

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string|list<string>> $rules
     */
    private function __construct(private readonly array $data, private readonly array $rules)
    {
        $this->run();
    }

    public static function make(array $data, array $rules): self
    {
        return new self($data, $rules);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** Première erreur de chaque champ. @return array<string, string> */
    public function firstErrors(): array
    {
        return array_map(static fn (array $list): string => $list[0], $this->errors);
    }

    /** Seuls les champs déclarés dans les règles (texte nettoyé par trim). @return array<string, mixed> */
    public function validated(): array
    {
        return $this->validated;
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleSet) {
            $rules = is_array($ruleSet) ? $ruleSet : explode('|', $ruleSet);
            $value = $this->data[$field] ?? null;
            if (is_string($value) && !in_array('raw', $rules, true)) {
                $value = trim($value);
            }
            $isEmpty = $value === null || $value === '' || $value === [];

            if ($isEmpty) {
                if (in_array('required', $rules, true)) {
                    $this->addError($field, 'This field is required.');
                } else {
                    $this->validated[$field] = null;
                }
                continue;
            }

            $isNumeric = (bool) array_intersect($rules, ['int', 'numeric', 'decimal']);
            foreach ($rules as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $error = $this->check($name, $param, $value, $isNumeric);
                if ($error !== null) {
                    $this->addError($field, $error);
                    break; // une erreur par champ suffit
                }
            }
            if (!isset($this->errors[$field])) {
                $this->validated[$field] = $value;
            }
        }
    }

    private function check(string $name, ?string $param, mixed $value, bool $isNumeric): ?string
    {
        $str = is_scalar($value) ? (string) $value : '';

        return match ($name) {
            'required', 'raw' => null,
            'string' => is_string($value) ? null : 'Must be a text value.',
            'int' => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : 'Must be a whole number.',
            'numeric' => is_numeric($value) ? null : 'Must be a number.',
            'decimal' => preg_match('/^-?\d+(\.\d{1,2})?$/', $str) ? null : 'Must be an amount with at most 2 decimals.',
            'bool' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false', 'on'], true) ? null : 'Must be true or false.',
            'email' => filter_var($str, FILTER_VALIDATE_EMAIL) !== false ? null : 'Must be a valid email address.',
            'date' => $this->isDate($str) ? null : 'Must be a date (YYYY-MM-DD).',
            'min' => $this->size($value, $isNumeric) >= (float) $param ? null
                : ($isNumeric ? "Must be at least {$param}." : "Must be at least {$param} characters."),
            'max' => $this->size($value, $isNumeric) <= (float) $param ? null
                : ($isNumeric ? "Must be at most {$param}." : "Must be at most {$param} characters."),
            'in' => in_array($str, explode(',', (string) $param), true) ? null : 'Invalid value.',
            'regex' => @preg_match((string) $param, $str) === 1 ? null : 'Invalid format.',
            'same' => $str === $this->otherValue((string) $param) ? null : 'Does not match.',
            'different' => strcasecmp(trim($str), trim($this->otherValue((string) $param))) !== 0 ? null : "Must be different from {$param}.",
            'min_age' => $this->isDate($str) && $this->age($str) >= (int) $param ? null : "You must be at least {$param} years old.",
            default => throw new \InvalidArgumentException("Unknown validation rule: {$name}"),
        };
    }

    private function otherValue(string $field): string
    {
        $other = $this->data[$field] ?? '';
        return is_scalar($other) ? (string) $other : ''; // valeur brute : comparaison exacte des mots de passe
    }

    private function age(string $birthDate): int
    {
        $birth = new \DateTimeImmutable($birthDate);
        $today = new \DateTimeImmutable('today');
        return $birth > $today ? -1 : $birth->diff($today)->y;
    }

    private function size(mixed $value, bool $isNumeric): float
    {
        if ($isNumeric && is_numeric($value)) {
            return (float) $value;
        }
        return is_string($value) ? (float) mb_strlen($value) : (float) (is_array($value) ? count($value) : 0);
    }

    private function isDate(string $value): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
