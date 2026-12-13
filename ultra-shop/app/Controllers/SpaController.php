<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\ErrorHandler;
use App\Core\Response;
use App\Core\Vite;
use App\Services\CartService;
use App\Services\CurrencyContext;
use Throwable;

/**
 * Coquille HTML de l'application React : même page pour toutes les URL hors /api,
 * React Router affiche ensuite la bonne page (404 compris).
 */
final class SpaController extends Controller
{
    /** GET /{path} */
    public function show(string $path = ''): Response
    {
        // Fichier statique absent (/assets/x.css, /favicon.ico) : vraie 404, pas la coquille
        if (preg_match('#\.[A-Za-z0-9]{1,8}$#', $path)) {
            $this->notFound();
        }

        $user = null;
        $currency = ['current' => CurrencyContext::DEFAULT, 'available' => []];
        try {
            $user = Auth::user();
            $context = new CurrencyContext();
            $currency = ['current' => $context->current(), 'available' => $context->available()];
        } catch (Throwable $e) {
            ErrorHandler::report($e); // base indisponible : la page s'affiche, l'API répondra 503/500
        }

        $appName = (string) Config::get('app.name', 'Ultra');
        return $this->view('spa', [
            'title' => $appName,
            'assets' => Vite::assets(),
            'boot' => [
                'appName' => $appName,
                'basePath' => $this->request->basePath(),
                'csrfToken' => Csrf::token(),
                'user' => $user, // profil public, jamais password_hash
                'currency' => $currency['current'],
                'currencies' => $currency['available'],
                'cartCount' => CartService::count(), // session seule, sans SQL
            ],
        ], 200, null)->withHeader('Cache-Control', 'no-store');
    }
}
