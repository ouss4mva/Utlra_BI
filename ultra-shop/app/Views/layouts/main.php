<?php

declare(strict_types=1);

/**
 * Layout commun.
 * @var string      $content    HTML de la vue (déjà échappé par la vue)
 * @var string      $appName
 * @var string|null $title
 * @var array|null  $authUser   client connecté (profil public) — donnée partagée
 * @var string|null $csrfToken  donnée partagée
 * @var list<array{type:string, message:string}>|null $flashes  donnée partagée
 */

use App\Core\View;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? $appName) ?></title>
    <meta name="base-url" content="<?= e(rtrim(url('/'), '/')) ?>">
    <?php if (!empty($csrfToken)): ?>
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <?php endif; ?>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
    <?= View::partial('partials/nav', [
        'appName' => $appName,
        'authUser' => $authUser ?? null,
        'csrfToken' => $csrfToken ?? '',
    ]) ?>

    <main class="container">
        <?= View::partial('partials/flash', ['flashes' => $flashes ?? []]) ?>
        <?= $content ?>
    </main>

    <?= View::partial('partials/footer', ['appName' => $appName]) ?>

    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
