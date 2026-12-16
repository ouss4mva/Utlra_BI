<?php

declare(strict_types=1);

/**
 * Page d'erreur générique (500 et codes sans vue dédiée).
 * @var int         $status
 * @var string      $message
 * @var string|null $debug  détail technique, uniquement si app.debug = true
 */

$status ??= 500;

?>
<section class="error-page">
    <p class="error-code"><?= e($status) ?></p>
    <?php if ($status >= 500): ?>
        <h1>Something went wrong</h1>
        <p class="muted">We could not process your request. Please try again in a few minutes.</p>
    <?php else: ?>
        <h1><?= e($message) ?></h1>
    <?php endif; ?>
    <p class="actions">
        <a class="button" href="<?= e(url('/')) ?>">Back to home</a>
    </p>

    <?php if (!empty($debug)): ?>
        <pre class="debug"><?= e($debug) ?></pre>
    <?php endif; ?>
</section>
