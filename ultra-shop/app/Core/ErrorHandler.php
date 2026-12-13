<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Convertit erreurs et exceptions en page 404/500 (pages) ou en JSON (/api),
 * journalise les erreurs serveur dans storage/logs, n'affiche jamais de trace hors mode debug.
 */
final class ErrorHandler
{
    private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

    private static ?Request $request = null;
    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        error_reporting(E_ALL);
        ini_set('display_errors', '0');        // rien n'est jamais affiché par PHP lui-même
        ini_set('display_startup_errors', '0');
        ini_set('log_errors', '1');

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleUncaught']);
        register_shutdown_function([self::class, 'handleShutdown']);
        self::$registered = true;
    }

    public static function setRequest(Request $request): void
    {
        self::$request = $request;
    }

    /** Warnings et notices deviennent des exceptions ; les dépréciations sont seulement journalisées. */
    public static function handleError(int $level, string $message, string $file = '', int $line = 0): bool
    {
        if (!(error_reporting() & $level)) {
            return false; // erreur masquée par @
        }
        if ($level === E_DEPRECATED || $level === E_USER_DEPRECATED) {
            Logger::warning("Deprecated: {$message}", ['file' => $file, 'line' => $line]);
            return true;
        }
        throw new ErrorException($message, 0, $level, $file, $line);
    }

    public static function handleUncaught(Throwable $e): void
    {
        if (PHP_SAPI === 'cli') {
            self::report($e);
            fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
            if (Config::debug()) {
                fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . PHP_EOL . $e->getTraceAsString() . PHP_EOL);
            }
            exit(1);
        }
        self::discardOutput(0);
        $request = self::$request ?? self::tryRequest();
        self::render($e, $request)->send($request?->method() !== 'HEAD');
    }

    /** Erreurs fatales (mémoire, temps d'exécution, erreur de compilation). */
    public static function handleShutdown(): void
    {
        $error = error_get_last();
        if ($error === null || !($error['type'] & self::FATAL)) {
            return;
        }
        $e = new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']);
        if (PHP_SAPI === 'cli') {
            self::report($e);
            return;
        }
        self::discardOutput(0);
        self::render($e, self::$request ?? self::tryRequest())->send();
    }

    /** Construit la réponse d'erreur adaptée (HTML ou JSON). */
    public static function render(Throwable $e, ?Request $request): Response
    {
        $status = $e instanceof HttpException ? $e->getStatus() : 500;
        if ($status >= 500) {
            self::report($e, $request);
        }

        $debug = Config::debug();
        $public = $e instanceof HttpException ? $e->getMessage() : Response::statusText($status);
        $message = ($debug && !$e instanceof HttpException) ? $e->getMessage() : $public;

        $isApi = $request !== null ? $request->wantsJson() : self::uriLooksLikeApi();
        $response = $isApi
            ? Response::jsonError($message, $status, $e instanceof HttpException ? $e->getFields() : null)
            : Response::html(self::renderHtml($status, $public, $debug ? $e : null), $status);

        if ($e instanceof HttpException) {
            foreach ($e->getHeaders() as $name => $value) {
                $response = $response->withHeader($name, $value);
            }
        }
        return $response;
    }

    /** Journalise une erreur serveur (avec la requête si connue). */
    public static function report(Throwable $e, ?Request $request = null): void
    {
        $request ??= self::$request;
        Logger::error(get_class($e) . ': ' . $e->getMessage(), [
            'file' => $e->getFile() . ':' . $e->getLine(),
            'request' => $request ? $request->method() . ' ' . $request->path() : (PHP_SAPI === 'cli' ? 'cli' : null),
            'ip' => $request?->ip(),
            'trace' => explode("\n", $e->getTraceAsString()),
        ]);
    }

    private static function renderHtml(int $status, string $message, ?Throwable $debug): string
    {
        $template = View::exists("errors/{$status}") ? "errors/{$status}" : 'errors/500';
        $data = [
            'title' => $status . ' ' . Response::statusText($status),
            'status' => $status,
            'message' => $message,
            'debug' => $debug ? get_class($debug) . ': ' . $debug->getMessage() . "\n"
                . $debug->getFile() . ':' . $debug->getLine() . "\n\n" . $debug->getTraceAsString() : null,
        ];
        try {
            return View::render($template, $data);
        } catch (Throwable $viewError) {
            // La vue d'erreur elle-même a échoué : page minimale
            self::report($viewError);
            return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . $status
                . '</title></head><body><h1>' . $status . ' ' . e(Response::statusText($status))
                . '</h1><p>Please try again later.</p></body></html>';
        }
    }

    private static function tryRequest(): ?Request
    {
        try {
            return PHP_SAPI === 'cli' ? null : Request::fromGlobals();
        } catch (Throwable) {
            return null;
        }
    }

    private static function uriLooksLikeApi(): bool
    {
        return str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/');
    }

    private static function discardOutput(int $level): void
    {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }
}
