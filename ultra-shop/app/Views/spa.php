<?php

declare(strict_types=1);

/**
 * Coquille HTML de l'application React (sans layout).
 * @var string               $title
 * @var array|null           $assets  App\Core\Vite::assets() (null : frontend non compilé)
 * @var array<string, mixed> $boot    données lues par frontend/src/boot.js
 */

// JSON sûr dans une balise <script> : <, >, &, ' et " sont échappés
$bootJson = json_encode(
    $boot,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <?php foreach ($assets['styles'] ?? [] as $href): ?>
    <link rel="stylesheet" href="<?= e($href) ?>">
    <?php endforeach; ?>
    <?php if ($assets === null): ?>
    <link rel="stylesheet" href="<?= e(asset('css/error.css')) ?>">
    <?php endif; ?>
</head>
<body>
    <div id="root">
        <noscript>Ultra needs JavaScript to run. Please enable it in your browser.</noscript>
        <?php if ($assets === null): ?>
        <main class="container error-page">
            <h1>Frontend not built</h1>
            <p class="muted">Run <code>npm install</code> then <code>npm run build</code> in the <code>frontend/</code> folder.</p>
        </main>
        <?php endif; ?>
    </div>

    <script type="application/json" id="ultra-boot"><?= $bootJson ?></script>

    <?php if (!empty($assets['refresh'])): ?>
    <script type="module">
        import RefreshRuntime from '<?= e($assets['refresh']) ?>';
        RefreshRuntime.injectIntoGlobalHook(window);
        window.$RefreshReg$ = () => {};
        window.$RefreshSig$ = () => (type) => type;
        window.__vite_plugin_react_preamble_installed__ = true;
    </script>
    <?php endif; ?>
    <?php foreach ($assets['scripts'] ?? [] as $src): ?>
    <script type="module" src="<?= e($src) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
