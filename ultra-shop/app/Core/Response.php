<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Réponse HTTP. Toute réponse JSON passe par l'enveloppe unique :
 *   {"ok":true,"data":...}  ou  {"ok":false,"error":"message"}
 */
final class Response
{
    private const STATUS_TEXTS = [
        200 => 'OK', 201 => 'Created', 204 => 'No Content',
        301 => 'Moved Permanently', 302 => 'Found', 303 => 'See Other',
        400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
        405 => 'Method Not Allowed', 409 => 'Conflict', 419 => 'Page Expired',
        422 => 'Unprocessable Entity', 429 => 'Too Many Requests',
        500 => 'Internal Server Error', 503 => 'Service Unavailable',
    ];

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** Succès : {"ok":true,"data":...} (+ "meta" : pagination d'une liste) */
    public static function json(mixed $data = null, int $status = 200, ?array $meta = null): self
    {
        $payload = ['ok' => true, 'data' => $data];
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }
        return self::rawJson($payload, $status);
    }

    /** Échec : {"ok":false,"error":"..."} (+ "fields" : erreurs par champ, ex. validation) */
    public static function jsonError(string $message, int $status = 400, ?array $fields = null): self
    {
        $payload = ['ok' => false, 'error' => $message];
        if ($fields !== null && $fields !== []) {
            $payload['fields'] = $fields;
        }
        return self::rawJson($payload, $status);
    }

    private static function rawJson(array $payload, int $status): self
    {
        return new self(
            json_encode($payload, self::JSON_FLAGS),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']
        );
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($text, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** Redirection ; un chemin interne ("/x") est préfixé par le dossier de base. */
    public static function redirect(string $to, int $status = 303): self
    {
        if (str_starts_with($to, '/') && !str_starts_with($to, '//')) {
            $to = url($to);
        }
        return new self('', $status, ['Location' => $to]);
    }

    public static function statusText(int $status): string
    {
        return self::STATUS_TEXTS[$status] ?? 'Error';
    }

    public function withStatus(int $status): self
    {
        $clone = clone $this;
        $clone->status = $status;
        return $clone;
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(bool $withBody = true): void
    {
        if (!headers_sent()) {
            // Ligne de statut complète : sinon Apache transforme les codes non standard (419) en 500
            $protocol = (string) ($_SERVER['SERVER_PROTOCOL'] ?? '');
            $protocol = preg_match('#^HTTP/\d(\.\d)?$#', $protocol) ? $protocol : 'HTTP/1.1';
            header(sprintf('%s %d %s', $protocol, $this->status, self::statusText($this->status)), true, $this->status);
            // En-têtes de sécurité par défaut (la CSP ne limite pas les scripts : PayPal et Vite en dev restent possibles)
            $defaults = [
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'DENY',
                'Referrer-Policy' => 'strict-origin-when-cross-origin',
                'Content-Security-Policy' => "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'",
                'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(self "https://www.paypal.com")',
                'X-Permitted-Cross-Domain-Policies' => 'none',
            ];
            $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
            if ($https !== '' && $https !== 'off') {
                $defaults['Strict-Transport-Security'] = 'max-age=31536000'; // HTTPS seulement
            }
            foreach ($this->headers + $defaults as $name => $value) {
                header($name . ': ' . str_replace(["\r", "\n"], '', $value), true);
            }
        }
        if ($withBody) {
            echo $this->body;
        }
    }
}
