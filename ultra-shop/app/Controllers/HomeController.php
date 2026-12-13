<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Models\Geo;

final class HomeController extends Controller
{
    /** GET / */
    public function index(): Response
    {
        return $this->view('home', [
            'title' => 'Ultra — Clothing without borders',
            'countries' => (new Geo())->countries(), // même modèle que l'API /api/v1/countries
        ]);
    }
}
