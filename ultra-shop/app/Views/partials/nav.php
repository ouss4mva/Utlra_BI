<?php

declare(strict_types=1);

/**
 * @var string     $appName
 * @var array|null $authUser
 * @var string     $csrfToken
 */

?>
<header class="site-header">
    <nav class="container nav" aria-label="Main">
        <a class="logo" href="<?= e(url('/')) ?>" aria-label="<?= e($appName) ?> home">
            <img src="<?= e(asset('img/logo.svg')) ?>" alt="" width="28" height="28">
            <span>ULTRA</span>
        </a>
        <ul class="nav-links">
            <!-- Liens inactifs pour l'instant : activés avec le catalogue -->
            <li><span class="nav-link is-disabled" aria-disabled="true">Home</span></li>
            <li><span class="nav-link is-disabled" aria-disabled="true" title="Coming soon">Shop</span></li>
        </ul>
        <ul class="nav-links nav-user">
            <?php if ($authUser !== null): ?>
                <li class="nav-hello">Hi, <?= e($authUser['first_name']) ?></li>
                <li><a class="nav-link" href="<?= e(url('/account')) ?>">Account</a></li>
                <li>
                    <form method="post" action="<?= e(url('/logout')) ?>" class="inline-form">
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="link-button">Logout</button>
                    </form>
                </li>
            <?php else: ?>
                <li><a class="nav-link" href="<?= e(url('/login')) ?>">Login</a></li>
                <li><a class="button button-small" href="<?= e(url('/register')) ?>">Register</a></li>
            <?php endif; ?>
        </ul>
    </nav>
</header>
