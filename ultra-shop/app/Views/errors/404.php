<?php

declare(strict_types=1);

/** @var string $message */

?>
<section class="error-page">
    <p class="error-code">404</p>
    <h1>Page not found</h1>
    <p class="muted">The page you are looking for does not exist or has moved.</p>
    <p class="actions">
        <a class="button" href="<?= e(url('/')) ?>">Back to home</a>
        <a href="<?= e(url('/shop')) ?>">Browse the shop</a>
    </p>
</section>
