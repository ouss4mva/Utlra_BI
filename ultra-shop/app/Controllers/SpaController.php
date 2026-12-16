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
use App\Services\CatalogService;
use App\Services\CurrencyContext;
use App\Services\ShippingService;
use Throwable;

/**
 * Coquille HTML de l'application React : même page pour toutes les URL hors /api,
 * React Router affiche ensuite la bonne page (404 compris).
 */
final class SpaController extends Controller
{
    /** Pages connues de React : toute autre URL reçoit la même coquille avec le statut 404 (React affiche « Page not found »). */
    private const PAGES = '#^(|shop|cart|login|register|checkout|products/[a-z0-9-]{1,180}|orders/\d{1,9}/confirmation'
        . '|account(/(profile|password|orders|orders/\d{1,9}|returns))?)$#';

    /** GET /{path} */
    public function show(string $path = ''): Response
    {
        // Fichier statique absent (/assets/x.css, /favicon.ico) : vraie 404, pas la coquille
        if (preg_match('#\.[A-Za-z0-9]{1,8}$#', $path)) {
            $this->notFound();
        }
        return $this->shell(preg_match(self::PAGES, trim($path, '/')) === 1 ? 200 : 404);
    }

    /**
     * GET /admin et /admin/... : visiteur -> connexion (puis retour ici) ; client non admin -> 404, exactement
     * comme une URL inconnue (l'espace admin n'est pas révélé) ; admin -> coquille, React charge l'espace admin.
     */
    public function admin(string $rest = ''): Response
    {
        if (!Auth::check()) {
            return $this->redirect('/login?next=' . rawurlencode('/admin' . $rest));
        }
        return $this->shell(Auth::isAdmin() ? 200 : 404);
    }

    /**
     * Seuils de livraison offerte par devise (config, sans SQL) : { EUR: {amount, currency, formatted}, ... }.
     * Réglages absents : liste vide, la page s'affiche quand même.
     * @return array<string, array{amount:int, currency:string, formatted:string}>
     */
    private static function freeShippingFrom(): array
    {
        try {
            $out = [];
            foreach ((new ShippingService())->freeFrom() as $currency => $cents) {
                $out[$currency] = CatalogService::money($cents, $currency);
            }
            return $out;
        } catch (Throwable $e) {
            ErrorHandler::report($e);
            return [];
        }
    }

    private function shell(int $status): Response
    {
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
                'freeShippingFrom' => self::freeShippingFrom(),
            ],
        ], $status, null)->withHeader('Cache-Control', 'no-store');
    }
}
