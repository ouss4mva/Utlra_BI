<?php

declare(strict_types=1);

/** @var string $message */

?>
<section class="error-page">
    <p class="error-code">403</p>
    <h1>Access denied</h1>
    <p class="muted">You are not allowed to open this page. If your session has expired, please sign in again.</p>
    <p class="actions">
        <a class="button" href="<?= e(url('/')) ?>">Back to home</a>
        <a href="<?= e(url('/login')) ?>">Sign in</a>
    </p>
</section>
