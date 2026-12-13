<?php

declare(strict_types=1);

/**
 * Formulaire de connexion.
 * @var string      $email
 * @var string      $next   chemin interne déjà validé
 * @var string|null $error
 */

?>
<section class="form-page form-narrow">
    <h1>Sign in</h1>
    <p class="muted">New to Ultra? <a href="<?= e(url('/register')) ?>">Create an account</a></p>

    <?php if ($error !== null): ?>
        <div class="flash flash-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login')) ?>" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">

        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" required autocomplete="email" value="<?= e($email) ?>">
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" required autocomplete="current-password">
        </div>

        <button type="submit" class="button">Sign in</button>
    </form>
</section>
