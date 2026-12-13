<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Response;
use App\Core\Utm;

/**
 * Espace client (page provisoire).
 */
final class AccountController extends Controller
{
    /** GET /account (derrière AuthMiddleware) */
    public function index(): Response
    {
        return $this->view('account/index', [
            'title' => 'My account',
            'user' => Auth::user(),
            'currency' => Auth::currency(),
            'utmFirst' => Utm::first(),
            'utmLast' => Utm::last(),
        ]);
    }
}
