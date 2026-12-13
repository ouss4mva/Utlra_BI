<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Requête HTTP courante. Le chemin est relatif au dossier de base,
 * ce qui permet de servir l'application depuis un sous-dossier de htdocs.
 */
final class Request
{
    /** @var array<string, mixed>|null corps décodé (JSON ou formulaire) */
    private ?array $body = null;

    /** @var array<string, string> paramètres de route ({slug}, {iso}...) */
    private array $routeParams = [];

    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $post
     * @param array<string, string> $headers clés en minuscules
     * @param array<string, mixed>  $server
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly string $basePath,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $headers = [],
        private readonly array $server = [],
        private readonly string $rawBody = '',
    ) {
    }

    public static function fromGlobals(?string $configuredBasePath = null): self
    {
        $server = $_SERVER;
        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $uriPath = rawurldecode((string) (parse_url($uri, PHP_URL_PATH) ?? '/'));
        $scriptName = str_replace('\\', '/', (string) ($server['SCRIPT_NAME'] ?? '/index.php'));

        $basePath = $configuredBasePath ?? self::detectBasePath($uriPath, $scriptName);

        // Chemin relatif au dossier de base, sans "/index.php" éventuel
        $path = $uriPath;
        if ($basePath !== '' && self::isPrefix($basePath, $path)) {
            $path = substr($path, strlen($basePath));
        }
        if (self::isPrefix('/index.php', $path)) {
            $path = substr($path, strlen('/index.php'));
        }
        $path = self::normalizePath($path);

        $headers = self::readHeaders($server);
        $rawBody = (string) file_get_contents('php://input');

        // Surcharge de méthode pour les formulaires HTML : <input name="_method" value="DELETE">
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $override = strtoupper((string) ($_POST['_method'] ?? ($headers['x-http-method-override'] ?? '')));
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        return new self($method, $path, $basePath, $_GET, $_POST, $headers, $server, $rawBody);
    }

    /**
     * Déduit le dossier de base à partir de SCRIPT_NAME :
     *  - php -S -t public          : SCRIPT_NAME=/index.php                 -> ""
     *  - XAMPP via /ultra-shop/public : SCRIPT_NAME=/ultra-shop/public/index.php -> "/ultra-shop/public"
     *  - XAMPP via /ultra-shop (.htaccess racine) : URI sans "/public"     -> "/ultra-shop"
     */
    public static function detectBasePath(string $uriPath, string $scriptName): string
    {
        $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        if ($scriptDir === '' || $scriptDir === '.') {
            return '';
        }
        if (self::isPrefix($scriptDir, $uriPath)) {
            return $scriptDir;
        }
        $parent = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
        if ($parent !== '' && $parent !== '.' && self::isPrefix($parent, $uriPath)) {
            return $parent;
        }
        return '';
    }

    private static function isPrefix(string $prefix, string $path): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . '/');
    }

    private static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');
        return preg_replace('#/+#', '/', $path) ?? '/';
    }

    /** @return array<string, string> */
    private static function readHeaders(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($server[$key])) {
                $headers[$name] = (string) $server[$key];
            }
        }
        return $headers;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    /** Chaîne de requête brute ("a=1&b=2"), sans le "?". */
    public function queryString(): string
    {
        return (string) ($this->server['QUERY_STRING'] ?? http_build_query($this->query));
    }

    /** Chemin + query, relatif au dossier de base : "/account?tab=orders" */
    public function pathWithQuery(): string
    {
        $qs = $this->queryString();
        return $this->path . ($qs !== '' ? '?' . $qs : '');
    }

    /**
     * Valide une cible de redirection : seulement un chemin interne qui commence par un seul "/".
     * Refuse "//evil.example", "/\evil", "https://...", les caractères de contrôle.
     */
    public static function safeInternalPath(mixed $target, string $default = '/'): string
    {
        if (!is_string($target) || $target === '' || strlen($target) > 2000) {
            return $default;
        }
        if ($target[0] !== '/' || (isset($target[1]) && ($target[1] === '/' || $target[1] === '\\'))) {
            return $default;
        }
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $target)) {
            return $default; // caractères de contrôle ou antislash
        }
        return $target;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->query : ($this->query[$key] ?? $default);
    }

    /** Corps de la requête : JSON si Content-Type application/json, sinon formulaire. */
    public function input(?string $key = null, mixed $default = null): mixed
    {
        if ($this->body === null) {
            $this->body = $this->post;
            if ($this->isJson()) {
                $decoded = json_decode($this->rawBody, true);
                $this->body = is_array($decoded) ? $decoded : [];
            }
        }
        return $key === null ? $this->body : ($this->body[$key] ?? $default);
    }

    /** Valeur de la query, puis du corps. */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $this->input($key, $default);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    public function isJson(): bool
    {
        return str_contains(strtolower((string) $this->header('content-type', '')), 'application/json');
    }

    /** Adresse IP du client (REMOTE_ADDR uniquement : les en-têtes de proxy ne sont pas fiables). */
    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return (string) $this->header('user-agent', '');
    }

    public function isSecure(): bool
    {
        $https = strtolower((string) ($this->server['HTTPS'] ?? ''));
        return ($https !== '' && $https !== 'off') || (string) ($this->server['SERVER_PORT'] ?? '') === '443';
    }

    public function isApi(): bool
    {
        return $this->path === '/api' || str_starts_with($this->path, '/api/');
    }

    public function wantsJson(): bool
    {
        return $this->isApi() || str_contains((string) $this->header('accept', ''), 'application/json');
    }

    /** @param array<string, string> $params */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function param(string $name, ?string $default = null): ?string
    {
        return $this->routeParams[$name] ?? $default;
    }
}
