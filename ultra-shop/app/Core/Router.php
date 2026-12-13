<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\MiddlewareInterface;
use Closure;
use LogicException;

/**
 * Routeur : GET/POST/PUT/PATCH/DELETE, paramètres {slug} ou {id:\d+},
 * groupes avec préfixe et middlewares.
 */
final class Router
{
    /** @var list<array{method:string, pattern:string, regex:string, handler:mixed, middleware:list<string>}> */
    private array $routes = [];

    /** Pile des groupes en cours : préfixe et middlewares cumulés */
    private string $prefix = '';
    /** @var list<string> */
    private array $groupMiddleware = [];

    /** @var array<string, class-string<MiddlewareInterface>> alias => classe */
    private array $aliases = [];

    public function get(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('POST', $pattern, $handler, $middleware);
    }

    public function put(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('PUT', $pattern, $handler, $middleware);
    }

    public function patch(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('PATCH', $pattern, $handler, $middleware);
    }

    public function delete(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('DELETE', $pattern, $handler, $middleware);
    }

    /**
     * @param array{prefix?:string, middleware?:list<string>} $options
     * @param callable(Router):void $routes
     */
    public function group(array $options, callable $routes): void
    {
        $previousPrefix = $this->prefix;
        $previousMiddleware = $this->groupMiddleware;

        $this->prefix .= '/' . trim((string) ($options['prefix'] ?? ''), '/');
        $this->prefix = rtrim($this->prefix, '/');
        $this->groupMiddleware = array_merge($this->groupMiddleware, $options['middleware'] ?? []);

        try {
            $routes($this);
        } finally {
            $this->prefix = $previousPrefix;
            $this->groupMiddleware = $previousMiddleware;
        }
    }

    /** Nom court d'un middleware : $router->alias('auth', AuthMiddleware::class) puis 'auth' ou 'role:admin'. */
    public function alias(string $name, string $class): void
    {
        $this->aliases[$name] = $class;
    }

    public function add(string $method, string $pattern, mixed $handler, array $middleware = []): self
    {
        $full = '/' . trim($this->prefix . '/' . trim($pattern, '/'), '/');
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $full,
            'regex' => self::compile($full),
            'handler' => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
        return $this;
    }

    /** /products/{slug} -> #^/products/(?P<slug>[^/]+)$# */
    private static function compile(string $pattern): string
    {
        $regex = '';
        $offset = 0;
        // la contrainte peut contenir un quantificateur : {iso:[A-Za-z]{2}}
        preg_match_all('#\{([a-zA-Z_][a-zA-Z0-9_]*)(?::((?:[^{}]|\{[^{}]*\})+))?\}#', $pattern, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $m) {
            $regex .= preg_quote(substr($pattern, $offset, $m[0][1] - $offset), '#');
            $constraint = isset($m[2]) && $m[2][0] !== '' ? $m[2][0] : '[^/]+';
            $regex .= '(?P<' . $m[1][0] . '>' . $constraint . ')';
            $offset = $m[0][1] + strlen($m[0][0]);
        }
        $regex .= preg_quote(substr($pattern, $offset), '#');
        return '#^' . $regex . '$#u';
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path(), $matches)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $request->setRouteParams($params);
            return $this->runPipeline($route, $request, $params);
        }

        if ($allowed !== []) {
            throw new HttpException(405, 'Method Not Allowed', ['Allow' => implode(', ', array_unique($allowed))]);
        }
        throw HttpException::notFound();
    }

    /** Exécute les middlewares dans l'ordre, puis le contrôleur. */
    private function runPipeline(array $route, Request $request, array $params): Response
    {
        $core = fn (Request $req): Response => $this->callHandler($route['handler'], $req, $params);

        $pipeline = array_reduce(
            array_reverse($route['middleware']),
            fn (Closure $next, string $definition): Closure =>
                fn (Request $req): Response => $this->makeMiddleware($definition)->handle($req, $next),
            $core
        );

        return $pipeline($request);
    }

    private function callHandler(mixed $handler, Request $request, array $params): Response
    {
        if ($handler instanceof Closure) {
            $response = $handler($request, ...$params);
        } elseif (is_array($handler) && count($handler) === 2) {
            [$class, $action] = $handler;
            $controller = new $class($request);
            if (!method_exists($controller, $action)) {
                throw new LogicException("Unknown action {$class}::{$action}");
            }
            $response = $controller->{$action}(...$params); // arguments nommés
        } else {
            throw new LogicException('Invalid route handler');
        }

        if (!$response instanceof Response) {
            throw new LogicException('A route handler must return a Response');
        }
        return $response;
    }

    /** 'role:admin,editor' -> new RoleMiddleware('admin', 'editor') */
    private function makeMiddleware(string $definition): MiddlewareInterface
    {
        [$name, $args] = array_pad(explode(':', $definition, 2), 2, '');
        $class = $this->aliases[$name] ?? $name;
        $arguments = $args === '' ? [] : explode(',', $args);
        $middleware = new $class(...$arguments);
        if (!$middleware instanceof MiddlewareInterface) {
            throw new LogicException("{$class} must implement MiddlewareInterface");
        }
        return $middleware;
    }

    /** @return list<array{method:string, pattern:string}> pour le débogage */
    public function routes(): array
    {
        return array_map(fn (array $r): array => ['method' => $r['method'], 'pattern' => $r['pattern']], $this->routes);
    }
}
