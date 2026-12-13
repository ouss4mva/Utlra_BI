<?php

declare(strict_types=1);

/**
 * Page d'accueil.
 * @var list<array{iso_code:string, name:string, region:string, currency_code:string, currency_symbol:string}> $countries
 */

?>
<section class="hero">
    <p class="eyebrow">New season</p>
    <h1>Clothing without borders.</h1>
    <p class="lead">Ultra designs essentials for women, men and kids, shipped across five countries in your own currency.</p>
    <p><span class="button is-disabled" aria-disabled="true">Shop opening soon</span></p>
</section>

<section class="panel">
    <h2>We deliver to</h2>
    <?php if ($countries === []): ?>
        <p class="muted">No delivery country configured yet. Load the reference data (countries, currencies) to see them here.</p>
    <?php else: ?>
        <ul class="country-list">
            <?php foreach ($countries as $country): ?>
                <li>
                    <span class="iso"><?= e($country['iso_code']) ?></span>
                    <span class="country-name"><?= e($country['name']) ?></span>
                    <span class="currency"><?= e($country['currency_symbol']) ?> <?= e($country['currency_code']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="panel status">
    <h2>System status</h2>
    <p>API: <span class="badge" data-health>checking…</span></p>
</section>
