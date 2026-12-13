<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthException;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Geo;
use App\Services\AuthService;

/**
 * Pages d'inscription, de connexion et de déconnexion. Toute la logique est dans AuthService.
 */
final class AuthController extends Controller
{
    private const DEFAULT_REDIRECT = '/account';
    /** Champs jamais renvoyés dans le formulaire réaffiché */
    private const SECRET_FIELDS = ['password', 'password_confirmation', '_csrf'];

    /** GET /register */
    public function showRegister(): Response
    {
        return $this->registerForm([], []);
    }

    /** POST /register */
    public function register(): Response
    {
        try {
            $user = (new AuthService())->register((array) $this->request->input());
        } catch (ValidationException $e) {
            return $this->registerForm($this->oldInput(), $e->getFields(), $e->getStatus());
        }
        Session::flash('success', 'Welcome to Ultra, ' . $user['first_name'] . '! Your account has been created.');
        return $this->redirect(self::DEFAULT_REDIRECT);
    }

    /** GET /login?next=/chemin */
    public function showLogin(): Response
    {
        return $this->loginForm('', $this->request->query('next'));
    }

    /** POST /login */
    public function login(): Response
    {
        $email = $this->inputString('email');
        $next = $this->request->input('next');
        try {
            $user = (new AuthService())->login($email, $this->inputString('password'), $this->request->ip());
        } catch (AuthException | ValidationException $e) {
            $message = $e instanceof AuthException ? $e->getMessage() : 'Please enter your email and password.';
            return $this->loginForm($email, $next, $message, $e->getStatus());
        }
        Session::flash('success', 'Welcome back, ' . $user['first_name'] . '.');
        return $this->redirect(Request::safeInternalPath($next, self::DEFAULT_REDIRECT));
    }

    /** POST /logout */
    public function logout(): Response
    {
        (new AuthService())->logout();
        return $this->redirect('/');
    }

    /**
     * @param array<string, mixed>  $old
     * @param array<string, string> $errors
     */
    private function registerForm(array $old, array $errors, int $status = 200): Response
    {
        $geo = new Geo();
        $country = is_string($old['country'] ?? null) ? $old['country'] : '';
        return $this->view('auth/register', [
            'title' => 'Create your account',
            'countries' => $geo->countries(),
            // Villes du pays déjà choisi (formulaire réaffiché, fonctionne aussi sans JavaScript)
            'cities' => preg_match('/^[A-Za-z]{2}$/', $country) ? $geo->citiesByCountryIso($country) : [],
            'old' => $old,
            'errors' => $errors,
        ], $status);
    }

    private function loginForm(string $email, mixed $next, ?string $error = null, int $status = 200): Response
    {
        return $this->view('auth/login', [
            'title' => 'Sign in',
            'email' => $email,
            'next' => Request::safeInternalPath($next, self::DEFAULT_REDIRECT),
            'error' => $error,
        ], $status);
    }

    /** @return array<string, mixed> saisie de l'utilisateur, sans les mots de passe */
    private function oldInput(): array
    {
        return array_diff_key((array) $this->request->input(), array_flip(self::SECRET_FIELDS));
    }
}
