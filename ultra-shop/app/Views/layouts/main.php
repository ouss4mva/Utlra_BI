<?php

declare(strict_types=1);

/**
 * Layout des rares pages HTML rendues par PHP : pages d'erreur (404 de fichier, 405, 500).
 * Toutes les autres pages sont rendues par React (voir spa.php).
 * @var string      $content  HTML de la vue (déjà échappé par la vue)
 * @var string      $appName
 * @var string|null $title
 */

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? $appName) ?></title>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/error.css')) ?>">
</head>
<body>
    <a class="visually-hidden" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="container">
            <a class="wordmark" href="<?= e(url('/')) ?>" aria-label="<?= e($appName) ?>, home">ULTRA</a>
        </div>
    </header>

    <main id="main" class="container">
        <?= $content ?>
    </main>

    <footer class="site-footer">
        <div class="container">Ultra · Clothing without borders</div>
    </footer>
</body>
</html>
