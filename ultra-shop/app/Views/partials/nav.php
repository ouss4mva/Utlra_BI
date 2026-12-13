<?php

declare(strict_types=1);

/** @var string $appName */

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
    </nav>
</header>
