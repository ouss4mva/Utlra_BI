<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Contrôleur de base. Un contrôleur lit la requête, appelle Models/Services,
 * puis renvoie une vue ou du JSON. Les paramètres de route arrivent en
 * arguments nommés : public function show(string $slug): Response
 */
abstract class Controller
{
    public function __construct(protected readonly Request $request)
    {
    }

    /** @param array<string, mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200, ?string $layout = View::DEFAULT_LAYOUT): Response
    {
        $data += ['flashes' => Session::pullFlashes()];
        return Response::html(View::render($template, $data, $layout), $status);
    }

    protected function json(mixed $data = null, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function jsonError(string $message, int $status = 400, ?array $details = null): Response
    {
        return Response::jsonError($message, $status, $details);
    }

    protected function redirect(string $to, int $status = 303): Response
    {
        return Response::redirect($to, $status);
    }

    protected function notFound(string $message = 'Not Found'): never
    {
        throw HttpException::notFound($message);
    }
}
