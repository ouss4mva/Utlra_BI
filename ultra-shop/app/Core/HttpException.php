<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Erreur HTTP volontaire (404, 403, 419...) : affichée telle quelle, non journalisée.
 * $fields porte les erreurs par champ (validation), renvoyées en JSON sous "fields".
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $fields
     */
    public function __construct(
        private readonly int $status,
        string $message = '',
        private readonly array $headers = [],
        private readonly array $fields = [],
    ) {
        parent::__construct($message !== '' ? $message : Response::statusText($status), $status);
    }

    public static function notFound(string $message = 'Not Found'): self
    {
        return new self(404, $message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /** @return array<string, string> */
    public function getFields(): array
    {
        return $this->fields;
    }
}
