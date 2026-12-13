<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Données refusées : 422 par défaut, 409 pour un conflit (e-mail déjà utilisé).
 * API : {"ok":false,"error":"Validation failed","fields":{"email":"..."}}
 */
final class ValidationException extends HttpException
{
    /** @param array<string, string> $fields champ => message */
    public function __construct(array $fields, string $message = 'Validation failed', int $status = 422)
    {
        parent::__construct($status, $message, [], $fields);
    }

    public static function conflict(string $field, string $fieldMessage, string $message): self
    {
        return new self([$field => $fieldMessage], $message, 409);
    }
}
