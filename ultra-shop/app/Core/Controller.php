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
        return Response::html(View::render($template, $data, $layout), $status);
    }

    protected function json(mixed $data = null, int $status = 200, ?array $meta = null): Response
    {
        return Response::json($data, $status, $meta);
    }

    protected function jsonError(string $message, int $status = 400, ?array $fields = null): Response
    {
        return Response::jsonError($message, $status, $fields);
    }

    protected function redirect(string $to, int $status = 303): Response
    {
        return Response::redirect($to, $status);
    }

    /** Valeur texte du corps de la requête ("" si absente ou si ce n'est pas un texte). */
    protected function inputString(string $key): string
    {
        $value = $this->request->input($key);
        return is_string($value) ? $value : '';
    }

    protected function notFound(string $message = 'Not Found'): never
    {
        throw HttpException::notFound($message);
    }
}
